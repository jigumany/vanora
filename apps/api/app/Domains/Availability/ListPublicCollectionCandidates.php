<?php

namespace App\Domains\Availability;

use App\Models\Organisation;
use App\Models\OrganisationService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ListPublicCollectionCandidates
{
    private const WINDOWS = [['00:00', '04:00'], ['04:00', '08:00'], ['08:00', '12:00'], ['12:00', '16:00'], ['16:00', '20:00'], ['20:00', '00:00']];

    public function __construct(private readonly CheckAvailability $availability) {}

    /** @return array{timezone:string,first_candidate_date:string,last_candidate_date:string,from_date:string,through_date:string,days:list<array{date:string,windows:list<array{starts_at:string,ends_at:string,label:string,status:string}>}>} */
    public function handle(int $organisationId, ?string $transportServicePublicId = null, ?string $fromDate = null): array
    {
        $organisation = Organisation::query()->findOrFail($organisationId);
        $timezone = $organisation->timezone;
        $service = OrganisationService::query()->where('organisation_id', $organisationId)
            ->where('is_enabled', true)->where('website_visible', true)
            ->whereHas('transportService', fn ($query) => $query->where('is_active', true)
                ->when($transportServicePublicId, fn ($query, $id) => $query->where('public_id', $id)))
            ->with('vehicleTypes')->first();
        if (! $service) {
            throw ValidationException::withMessages(['service_id' => 'No public transport service is available for scheduling.']);
        }

        $now = CarbonImmutable::now($timezone);
        $earliest = $now->addMinutes((int) $service->minimum_notice_minutes);
        $today = $now->startOfDay();
        // The 30-day cap bounds anonymous browsing only. A null service maximum
        // remains unlimited for booking eligibility and is never presented as a rule.
        $lastCandidateDate = $service->maximum_advance_days === null
            ? $today->addDays(30)
            : $today->addDays((int) $service->maximum_advance_days);
        $firstDate = $fromDate === null ? $today : CarbonImmutable::createFromFormat('!Y-m-d', $fromDate, $timezone);
        if (! $firstDate || $firstDate->lessThan($today) || $firstDate->greaterThan($lastCandidateDate)) {
            throw ValidationException::withMessages(['from_date' => 'Choose a date within the available browsing range.']);
        }
        $lastDate = $firstDate->addDays(13)->min($lastCandidateDate);
        $pairs = $this->verifiedPairs($organisationId, $service->vehicleTypes->modelKeys(), $firstDate, $lastDate);
        $days = [];

        for ($date = $firstDate; $date->lessThanOrEqualTo($lastDate); $date = $date->addDay()) {
            if ($date->isSameDay($today) && ! $service->same_day_accepted) {
                continue;
            }
            $windows = [];
            foreach (self::WINDOWS as [$startTime, $endTime]) {
                $startLocal = CarbonImmutable::createFromFormat('!Y-m-d H:i', $date->format('Y-m-d').' '.$startTime, $timezone);
                $endLocal = CarbonImmutable::createFromFormat('!Y-m-d H:i', $date->format('Y-m-d').' '.$endTime, $timezone);
                if (! $startLocal || ! $endLocal) {
                    continue;
                }
                if (! $endLocal->greaterThan($startLocal)) {
                    $endLocal = $endLocal->addDay();
                }
                if ($startLocal->lessThan($earliest)) {
                    continue;
                }
                $start = $startLocal->utc();
                $end = $endLocal->utc();
                $organisationOpen = $this->availability->handle($organisationId, 'organisation', $organisationId, $start, $end)['available'];
                if (! $organisationOpen) {
                    $status = 'unavailable';
                } elseif ($pairs === []) {
                    $status = 'provisional';
                } else {
                    $availablePairs = 0;
                    foreach ($pairs as $pair) {
                        if (($pair->effective_on !== null && $pair->effective_on > $date->format('Y-m-d'))
                            || ($pair->expires_on !== null && $pair->expires_on < $date->format('Y-m-d'))) {
                            continue;
                        }
                        if ($this->availability->handle($organisationId, 'vehicle', (int) $pair->vehicle_id, $start, $end)['available']
                            && $this->availability->handle($organisationId, 'workforce', (int) $pair->workforce_profile_id, $start, $end)['available']) {
                            $availablePairs++;
                            if ($availablePairs === 2) {
                                break;
                            }
                        }
                    }
                    $status = $availablePairs > 1 ? 'available' : ($availablePairs === 1 ? 'limited' : 'unavailable');
                }
                $windows[] = ['starts_at' => $start->toIso8601String(), 'ends_at' => $end->toIso8601String(),
                    'label' => $startTime.'–'.$endTime, 'status' => $status];
            }
            if ($windows !== []) {
                $days[] = ['date' => $date->format('Y-m-d'), 'windows' => $windows];
            }
        }

        return ['timezone' => $timezone, 'first_candidate_date' => $today->format('Y-m-d'), 'last_candidate_date' => $lastCandidateDate->format('Y-m-d'),
            'from_date' => $firstDate->format('Y-m-d'), 'through_date' => $lastDate->format('Y-m-d'), 'days' => $days];
    }

    /** @param list<int> $vehicleTypeIds @return list<object> */
    private function verifiedPairs(int $organisationId, array $vehicleTypeIds, CarbonImmutable $firstDate, CarbonImmutable $lastDate): array
    {
        return DB::table('driver_vehicle_authorisations as authorisations')
            ->join('vehicles', 'vehicles.id', '=', 'authorisations.vehicle_id')
            ->join('workforce_profiles', 'workforce_profiles.id', '=', 'authorisations.workforce_profile_id')
            ->join('organisation_memberships', 'organisation_memberships.id', '=', 'workforce_profiles.membership_id')
            ->join('users', 'users.id', '=', 'organisation_memberships.user_id')
            ->where('authorisations.organisation_id', $organisationId)->where('authorisations.status', 'active')
            ->where(fn ($query) => $query->whereNull('authorisations.effective_on')->orWhere('authorisations.effective_on', '<=', $lastDate->format('Y-m-d')))
            ->where(fn ($query) => $query->whereNull('authorisations.expires_on')->orWhere('authorisations.expires_on', '>=', $firstDate->format('Y-m-d')))
            ->where('vehicles.status', 'active')->where('vehicles.capacity_verified', true)
            ->when($vehicleTypeIds !== [], fn ($query) => $query->whereIn('vehicles.vehicle_type_id', $vehicleTypeIds))
            ->where('workforce_profiles.status', 'active')->where('workforce_profiles.can_drive', true)->where('workforce_profiles.driving_status', 'verified')
            ->where('organisation_memberships.status', 'active')->where('users.status', 'active')
            ->get(['authorisations.vehicle_id', 'authorisations.workforce_profile_id', 'authorisations.effective_on', 'authorisations.expires_on'])->all();
    }
}
