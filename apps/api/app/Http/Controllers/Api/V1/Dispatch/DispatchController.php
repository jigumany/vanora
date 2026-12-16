<?php

namespace App\Http\Controllers\Api\V1\Dispatch;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Availability\CheckAvailability;
use App\Domains\Capacity\RecommendVehicles;
use App\Domains\Dispatch\Actions\AllocateBookingResources;
use App\Domains\Eligibility\CheckOperationalEligibility;
use App\Domains\Fulfilment\Actions\RecordDriverMilestone;
use App\Domains\Fulfilment\Actions\ReportOperationalException;
use App\Domains\Fulfilment\Actions\ResolveOperationalException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dispatch\AllocateBookingRequest;
use App\Http\Requests\Dispatch\DriverMilestoneRequest;
use App\Http\Requests\Dispatch\ReportOperationalExceptionRequest;
use App\Http\Requests\Dispatch\ResolveOperationalExceptionRequest;
use App\Models\Booking;
use App\Models\OrganisationService;
use App\Models\Vehicle;
use App\Models\WorkforceProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DispatchController extends Controller
{
    public function allocate(AllocateBookingRequest $request, string $organisation, string $booking, OperationalPermissions $permissions, AllocateBookingResources $allocate): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.dispatch.manage'), 403);
        $data = $request->validated();
        if (($data['manual_capacity_override'] ?? false) && trim((string) ($data['reason'] ?? '')) === '') {
            abort(422, 'A reason is required for a manual capacity override.');
        }
        $allocation = $allocate->handle($context, $booking, $data['vehicle_id'], $data['driver_id'], $data['assistant_ids'] ?? [], $data['reason'] ?? null, $data['manual_capacity_override'] ?? false, $request->attributes->get('request_id'));

        return response()->json(['data' => ['allocation_id' => $allocation->public_id, 'booking_id' => $booking, 'status' => $allocation->status, 'vehicle_id' => $allocation->vehicle?->public_id, 'driver_id' => $allocation->driver?->public_id, 'assistant_ids' => $allocation->crew->pluck('public_id')->values()]], 201)->header('Cache-Control', 'private, no-store');
    }

    public function candidates(Request $request, string $organisation, string $booking, OperationalPermissions $permissions, RecommendVehicles $capacity, CheckAvailability $availability, CheckOperationalEligibility $eligibility): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.dispatch.view'), 403);
        $entry = Booking::query()->where('provider_organisation_id', $context->organisation->getKey())->where('public_id', $booking)->firstOrFail();
        if ($entry->operational_start_at === null || $entry->operational_end_at === null) {
            abort(422, 'Confirm an operational schedule before requesting dispatch candidates.');
        }
        $service = OrganisationService::query()->where('organisation_id', $context->organisation->getKey())->whereHas('transportService', fn ($query) => $query->where('public_id', $entry->snapshot['service']['service_id'] ?? null))->firstOrFail();
        $snapshot = $entry->snapshot['quotation_snapshot'] ?? [];
        $recommendations = $capacity->handle($context->organisation->getKey(), $service->public_id, $snapshot['inventory'] ?? [], true, $snapshot['inventory_totals']['required_equipment'] ?? []);
        $vehicleCandidates = [];
        foreach ($recommendations['recommendations'] as $candidate) {
            $vehicle = Vehicle::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $candidate['vehicle_id'])->first();
            if ($vehicle !== null && $availability->handle($context->organisation->getKey(), 'vehicle', $vehicle->getKey(), $entry->operational_start_at, $entry->operational_end_at)['available']) {
                $vehicleCandidates[] = $candidate;
            }
        }
        $drivers = WorkforceProfile::query()->where('organisation_id', $context->organisation->getKey())->where('status', 'active')->where('can_drive', true)->where('driving_status', 'verified')->whereHas('membership', fn ($query) => $query->where('status', 'active'))->orderBy('id')->limit(100)->get();
        $pairs = [];
        foreach (array_slice($vehicleCandidates, 0, 10) as $vehicleCandidate) {
            foreach ($drivers->take(25) as $driver) {
                $available = $availability->handle($context->organisation->getKey(), 'workforce', $driver->getKey(), $entry->operational_start_at, $entry->operational_end_at)['available'];
                if (! $available) {
                    continue;
                }
                $check = $eligibility->handle($context, ['service_id' => $service->public_id, 'vehicle_id' => $vehicleCandidate['vehicle_id'], 'driver_id' => $driver->public_id, 'crew_ids' => [], 'starts_at' => $entry->operational_start_at->toISOString(), 'ends_at' => $entry->operational_end_at->toISOString(), 'collection' => $entry->snapshot['journey']['collection'] ?? [], 'delivery' => $entry->snapshot['journey']['delivery'] ?? []]);
                $pairs[] = ['vehicle_id' => $vehicleCandidate['vehicle_id'], 'driver_id' => $driver->public_id, 'eligible' => $check['eligible'], 'reasons' => $check['reasons']];
            }
        }
        $assistants = WorkforceProfile::query()->where('organisation_id', $context->organisation->getKey())->where('status', 'active')->where('can_load', true)->whereHas('membership', fn ($query) => $query->where('status', 'active'))->orderBy('id')->limit(100)->get()->filter(fn (WorkforceProfile $profile): bool => $availability->handle($context->organisation->getKey(), 'workforce', $profile->getKey(), $entry->operational_start_at, $entry->operational_end_at)['available'])->map(fn (WorkforceProfile $profile): array => ['id' => $profile->public_id, 'reference' => $profile->reference])->values();

        return response()->json(['data' => ['vehicles' => $vehicleCandidates, 'drivers' => $drivers->map(fn (WorkforceProfile $profile): array => ['id' => $profile->public_id, 'reference' => $profile->reference])->values(), 'assistants' => $assistants, 'eligible_vehicle_driver_pairs' => $pairs, 'manual_review_required' => true, 'availability_is_schedule_only' => true]])->header('Cache-Control', 'private, no-store');
    }

    public function driverJobs(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->getKey();
        $driverBookingIds = DB::table('booking_allocations as a')->join('workforce_profiles as w', 'w.id', '=', 'a.driver_workforce_id')->join('organisation_memberships as m', function ($join): void {
            $join->on('m.id', '=', 'w.membership_id')->on('m.organisation_id', '=', 'w.organisation_id');
        })->where('m.user_id', $userId)->where('m.status', 'active')->where('w.status', 'active')->where('w.can_drive', true)->where('w.driving_status', 'verified')->where('a.status', 'allocated')->select('a.booking_id');
        $crewBookingIds = DB::table('booking_allocation_crew as c')->join('workforce_profiles as w', 'w.id', '=', 'c.workforce_id')->join('organisation_memberships as m', function ($join): void {
            $join->on('m.id', '=', 'w.membership_id')->on('m.organisation_id', '=', 'w.organisation_id');
        })->join('booking_allocations as a', 'a.id', '=', 'c.allocation_id')->where('m.user_id', $userId)->where('m.status', 'active')->where('a.status', 'allocated')->select('a.booking_id');
        $query = Booking::query()->where(fn ($q) => $q->whereIn('id', $driverBookingIds)->orWhereIn('id', $crewBookingIds))->with(['stops', 'contacts'])->orderBy('confirmed_start_at');
        $rows = $query->paginate(30);

        return response()->json(['data' => $rows->getCollection()->map(fn (Booking $booking): array => $this->driverView($booking))->values(), 'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'per_page' => $rows->perPage(), 'total' => $rows->total()]])->header('Cache-Control', 'private, no-store');
    }

    public function milestone(DriverMilestoneRequest $request, string $booking, RecordDriverMilestone $record): JsonResponse
    {
        $userId = (int) $request->user()->getKey();
        $assignment = DB::table('booking_allocations as a')->join('bookings as b', 'b.id', '=', 'a.booking_id')->join('workforce_profiles as w', function ($join): void {
            $join->on('w.id', '=', 'a.driver_workforce_id')->on('w.organisation_id', '=', 'a.organisation_id');
        })->join('organisation_memberships as m', function ($join): void {
            $join->on('m.id', '=', 'w.membership_id')->on('m.organisation_id', '=', 'w.organisation_id');
        })->where('b.public_id', $booking)->where('m.user_id', $userId)->where('m.status', 'active')->where('w.status', 'active')->where('w.can_drive', true)->where('w.driving_status', 'verified')->where('a.status', 'allocated')->first(['a.organisation_id']);
        abort_unless($assignment !== null, 404);
        $bookingEntry = $record->handle((int) $assignment->organisation_id, $booking, $userId, $request->validated('action'), $request->validated(), $request->attributes->get('request_id'));

        return response()->json(['data' => $this->driverView($bookingEntry->load(['stops', 'contacts']))])->header('Cache-Control', 'private, no-store');
    }

    public function reportException(ReportOperationalExceptionRequest $request, string $booking, ReportOperationalException $report): JsonResponse
    {
        $userId = (int) $request->user()->getKey();
        $assignment = DB::table('booking_allocations as a')->join('bookings as b', 'b.id', '=', 'a.booking_id')->join('workforce_profiles as w', function ($join): void {
            $join->on('w.id', '=', 'a.driver_workforce_id')->on('w.organisation_id', '=', 'a.organisation_id');
        })->join('organisation_memberships as m', function ($join): void {
            $join->on('m.id', '=', 'w.membership_id')->on('m.organisation_id', '=', 'w.organisation_id');
        })->where('b.public_id', $booking)->where('m.user_id', $userId)->where('m.status', 'active')->where('a.status', 'allocated')->first(['a.organisation_id']);
        abort_unless($assignment !== null, 404);
        $entry = $report->handle((int) $assignment->organisation_id, $booking, $userId, $request->validated(), $request->attributes->get('request_id'));

        return response()->json(['data' => ['id' => $entry->public_id, 'category' => $entry->category, 'severity' => $entry->severity, 'status' => $entry->status]], 201)->header('Cache-Control', 'private, no-store');
    }

    public function resolveException(ResolveOperationalExceptionRequest $request, string $organisation, string $booking, string $exception, OperationalPermissions $permissions, ResolveOperationalException $resolve): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.fulfilment.manage'), 403);
        $entry = $resolve->handle($context->organisation->getKey(), $booking, $exception, $context->user->getKey(), $request->validated('resolution_notes'), $request->attributes->get('request_id'));

        return response()->json(['data' => ['id' => $entry->public_id, 'status' => $entry->status, 'resolved_at' => $entry->resolved_at]])->header('Cache-Control', 'private, no-store');
    }

    private function context(Request $request): TenantContext
    { /** @var TenantContext */ return $request->attributes->get(TenantContext::class);
    }

    /** @return array<string,mixed> */
    private function driverView(Booking $booking): array
    {
        return ['id' => $booking->public_id, 'reference' => $booking->booking_reference, 'status' => $booking->status, 'fulfilment_status' => $booking->fulfilment_status, 'timezone' => $booking->snapshot['provider']['timezone'] ?? 'Europe/London', 'confirmed_start' => $booking->confirmed_start_at, 'estimated_delivery_start' => $booking->estimated_delivery_start_at, 'stops' => $booking->stops->map(function ($stop) use ($booking): array {
            $contact = $booking->contacts->firstWhere('role', $stop->type);

            return ['type' => $stop->type, 'location' => $stop->location_snapshot, 'instructions' => $stop->instructions, 'contact' => $contact ? ['name' => $contact->name, 'telephone' => $contact->telephone] : null];
        })->values()];
    }
}
