<?php

namespace App\Domains\Eligibility;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Availability\CheckAvailability;
use App\Domains\Geography\CoverageCheck;
use App\Enums\OrganisationStatus;
use App\Enums\VerificationStatus;
use App\Models\OrganisationService;
use App\Models\Vehicle;
use App\Models\WorkforceProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CheckOperationalEligibility
{
    public function __construct(
        private readonly CoverageCheck $coverage,
        private readonly CheckDocuments $documents,
        private readonly CheckAvailability $availability,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{eligible: bool, reasons: list<string>, manual_review_required: bool, availability_is_schedule_only: true}
     */
    public function handle(TenantContext $context, array $data): array
    {
        $organisationId = $context->organisation->getKey();
        $service = OrganisationService::query()->where('organisation_id', $organisationId)->where('public_id', $data['service_id'])->with(['transportService', 'vehicleTypes'])->firstOrFail();
        $vehicle = Vehicle::query()->where('organisation_id', $organisationId)->where('public_id', $data['vehicle_id'])->firstOrFail();
        $driver = WorkforceProfile::query()->where('organisation_id', $organisationId)->where('public_id', $data['driver_id'])->firstOrFail();
        $reasons = [];
        $start = CarbonImmutable::parse($data['starts_at'])->utc();
        $end = CarbonImmutable::parse($data['ends_at'])->utc();
        if ($end->getTimestamp() - $start->getTimestamp() > 14 * 86400) {
            throw ValidationException::withMessages(['ends_at' => 'Eligibility checks are limited to fourteen days.']);
        }
        if ($context->organisation->status !== OrganisationStatus::Active) {
            $reasons[] = 'ORGANISATION_SUSPENDED';
        }
        if ($context->organisation->verification_status !== VerificationStatus::Approved) {
            $reasons[] = 'ORGANISATION_NOT_APPROVED';
        }
        if (! $service->is_enabled || ! $service->transportService->is_active) {
            $reasons[] = 'SERVICE_DISABLED';
        }
        if ($service->manual_review_required) {
            $reasons[] = 'MANUAL_REVIEW_REQUIRED';
        }
        $businessNow = now($context->organisation->timezone)->toImmutable();
        if ($start->lessThan($businessNow->utc()->addMinutes($service->minimum_notice_minutes))) {
            $reasons[] = 'NOTICE_PERIOD_NOT_MET';
        }
        if ($service->maximum_advance_days !== null && $start->greaterThan($businessNow->utc()->addDays($service->maximum_advance_days))) {
            $reasons[] = 'ADVANCE_WINDOW_EXCEEDED';
        }
        if ($start->setTimezone($context->organisation->timezone)->isSameDay($businessNow) && ! $service->same_day_accepted) {
            $reasons[] = 'SAME_DAY_DISABLED';
        }
        if ($service->vehicleTypes->isNotEmpty() && ! $service->vehicleTypes->contains('id', $vehicle->vehicle_type_id)) {
            $reasons[] = 'SERVICE_VEHICLE_UNSUPPORTED';
        }
        if ($vehicle->status !== 'active') {
            $reasons[] = match ($vehicle->status) {
                'maintenance' => 'VEHICLE_UNDER_MAINTENANCE', 'retired' => 'VEHICLE_RETIRED', default => 'VEHICLE_INACTIVE'
            };
        }
        if ($vehicle->depot_id !== null && DB::table('depots')->where('id', $vehicle->depot_id)->where('organisation_id', $organisationId)->where('status', 'active')->doesntExist()) {
            $reasons[] = 'DEPOT_INACTIVE';
        }
        if (! $vehicle->capacity_verified) {
            $reasons[] = 'CAPACITY_UNVERIFIED';
        }
        if ($driver->status !== 'active') {
            $reasons[] = 'DRIVER_INACTIVE';
        }
        if (! $driver->can_drive) {
            $reasons[] = 'WORKFORCE_MEMBER_NOT_A_DRIVER';
        }
        if ($driver->driving_status !== 'verified') {
            $reasons[] = 'DRIVER_NOT_VERIFIED';
        }
        $driverMembershipActive = DB::table('organisation_memberships')->join('users', 'users.id', '=', 'organisation_memberships.user_id')
            ->where('organisation_memberships.id', $driver->membership_id)->where('organisation_memberships.organisation_id', $organisationId)
            ->where('organisation_memberships.status', 'active')->where('users.status', 'active')->exists();
        if (! $driverMembershipActive) {
            $reasons[] = 'DRIVER_MEMBERSHIP_REVOKED';
        }
        $startDate = $start->setTimezone($context->organisation->timezone)->toDateString();
        $endDate = $end->setTimezone($context->organisation->timezone)->toDateString();
        if (! $this->isAuthorised($organisationId, $driver->getKey(), $vehicle->getKey(), $startDate, $endDate)) {
            $reasons[] = 'DRIVER_NOT_AUTHORISED';
        }

        $crewIds = $data['crew_ids'] ?? [];
        if ($crewIds !== [] && ! $service->additional_labour_available) {
            $reasons[] = 'ADDITIONAL_LABOUR_UNAVAILABLE';
        }
        $crew = $crewIds === [] ? collect() : WorkforceProfile::query()->where('organisation_id', $organisationId)->whereIn('public_id', $crewIds)->get();
        if ($crew->count() !== count($crewIds) || $crew->contains(fn (WorkforceProfile $profile): bool => $profile->public_id === $driver->public_id)) {
            $reasons[] = 'CREW_MEMBER_INVALID';
        }
        if (1 + $crew->count() < $service->minimum_crew_size) {
            $reasons[] = 'CREW_INSUFFICIENT';
        }
        foreach ($crew as $member) {
            if ($member->status !== 'active' || ! $member->can_load) {
                $reasons[] = 'CREW_MEMBER_INACTIVE';

                continue;
            }
            if (! DB::table('organisation_memberships')->join('users', 'users.id', '=', 'organisation_memberships.user_id')
                ->where('organisation_memberships.id', $member->membership_id)->where('organisation_memberships.organisation_id', $organisationId)
                ->where('organisation_memberships.status', 'active')->where('users.status', 'active')->exists()) {
                $reasons[] = 'CREW_MEMBERSHIP_REVOKED';
            }
        }
        $businessDate = now($context->organisation->timezone)->toDateString();
        $subjects = [['organisation', $organisationId], ['vehicle', $vehicle->getKey()], ['workforce', $driver->getKey()], ...$crew->map(fn (WorkforceProfile $profile): array => ['workforce', $profile->getKey()])->all()];
        foreach ($subjects as [$type, $id]) {
            $reasons = array_merge($reasons, $this->documents->reasons($organisationId, $type, $id, $businessDate));
        }
        $licenceExpiresOn = $driver->getRawOriginal('licence_expires_on');
        if ($licenceExpiresOn !== null && Carbon::parse($licenceExpiresOn)->toDateString() < $businessDate) {
            $reasons[] = 'DOCUMENT_EXPIRED';
        }

        $coverageResult = $this->coverage->forOrganisation($organisationId, $data['collection'], $data['delivery']);
        if (! $coverageResult['collection_covered']) {
            $reasons[] = 'COLLECTION_OUTSIDE_COVERAGE';
        }
        if (! $coverageResult['delivery_covered']) {
            $reasons[] = 'DELIVERY_OUTSIDE_COVERAGE';
        }
        foreach ([['vehicle', $vehicle->getKey()], ['workforce', $driver->getKey()], ...$crew->map(fn (WorkforceProfile $profile): array => ['workforce', $profile->getKey()])->all()] as [$type, $id]) {
            if (! $this->availability->handle($organisationId, $type, $id, $start, $end, isset($data['reservation_group']) ? (string) $data['reservation_group'] : null)['available']) {
                $reasons[] = 'RESOURCE_UNAVAILABLE';
            }
        }

        $reasons = array_values(array_unique($reasons));

        return ['eligible' => $reasons === [], 'reasons' => $reasons, 'manual_review_required' => $service->manual_review_required, 'availability_is_schedule_only' => true];
    }

    private function isAuthorised(int $organisationId, int $workforceId, int $vehicleId, string $startDate, string $endDate): bool
    {
        return DB::table('driver_vehicle_authorisations')->where('organisation_id', $organisationId)->where('workforce_profile_id', $workforceId)
            ->where('vehicle_id', $vehicleId)->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('effective_on')->orWhere('effective_on', '<=', $startDate))
            ->where(fn ($query) => $query->whereNull('expires_on')->orWhere('expires_on', '>=', $endDate))->exists();
    }
}
