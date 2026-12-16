<?php

namespace App\Http\Controllers\Api\V1\Reservations;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Bookings\RecordBookingOutboxEvent;
use App\Domains\Capacity\RecommendVehicles;
use App\Domains\Eligibility\CheckOperationalEligibility;
use App\Domains\Reservations\Actions\ReserveResources;
use App\Domains\Reservations\Actions\TransitionReservationGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\CreateBookingReservationRequest;
use App\Models\Booking;
use App\Models\BookingAllocation;
use App\Models\BookingStatusHistory;
use App\Models\Vehicle;
use App\Models\WorkforceProfile;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingReservationController extends Controller
{
    public function hold(CreateBookingReservationRequest $request, string $organisation, string $booking, OperationalPermissions $permissions, ReserveResources $reserve): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.dispatch.manage'), 403);
        $entry = Booking::query()->where('provider_organisation_id', $context->organisation->getKey())->where('public_id', $booking)->firstOrFail();
        if ($entry->status !== 'confirmed' || $entry->operational_start_at === null || $entry->operational_end_at === null || CarbonImmutable::parse($entry->operational_start_at)->timestamp !== CarbonImmutable::parse($request->validated('starts_at'))->utc()->timestamp || CarbonImmutable::parse($entry->operational_end_at)->timestamp !== CarbonImmutable::parse($request->validated('ends_at'))->utc()->timestamp) {
            throw ValidationException::withMessages(['schedule' => 'Reservation holds must cover the confirmed operational interval.']);
        }
        $resources = [];
        foreach ($request->validated('resources') as $resource) {
            if (($resource['type'] === 'vehicle' && isset($resource['role'])) || ($resource['type'] === 'workforce' && ! in_array($resource['role'] ?? null, ['driver', 'assistant'], true))) {
                throw ValidationException::withMessages(['resources' => 'Every workforce reservation needs a driver or assistant role.']);
            }
            $model = $resource['type'] === 'vehicle'
                ? Vehicle::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $resource['id'])->firstOrFail()
                : WorkforceProfile::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $resource['id'])->firstOrFail();
            $resources[] = ['type' => $resource['type'], 'role' => $resource['role'] ?? null, 'id' => (int) $model->getKey()];
        }
        if (collect($resources)->where('type', 'vehicle')->count() !== 1 || collect($resources)->where('type', 'workforce')->where('role', 'driver')->count() !== 1) {
            throw ValidationException::withMessages(['resources' => 'A reservation group requires exactly one vehicle and one driver.']);
        }
        try {
            $ids = $reserve->handle($context->organisation->getKey(), $entry->getKey(), $resources, CarbonImmutable::parse($request->validated('starts_at'))->utc(), CarbonImmutable::parse($request->validated('ends_at'))->utc(), $context->user->getKey(), true);
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['resources' => $exception->getMessage()]);
        }
        $group = DB::table('resource_reservations')->whereIn('id', $ids)->value('reservation_group');
        $expiresAt = DB::table('resource_reservations')->whereIn('id', $ids)->min('hold_expires_at');

        return response()->json(['data' => ['group_id' => $group, 'status' => 'held', 'expires_at' => $expiresAt, 'resource_count' => count($ids)]], 201)->header('Cache-Control', 'private, no-store');
    }

    public function confirm(Request $request, string $organisation, string $booking, string $group, OperationalPermissions $permissions, CheckOperationalEligibility $eligibility, RecommendVehicles $capacity, TransitionReservationGroup $transition, RecordAuditEvent $audit, RecordBookingOutboxEvent $outbox): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.dispatch.manage'), 403);
        $entry = Booking::query()->where('provider_organisation_id', $context->organisation->getKey())->where('public_id', $booking)->firstOrFail();
        $rows = DB::table('resource_reservations')->where('organisation_id', $context->organisation->getKey())->where('booking_id', $entry->getKey())->where('reservation_group', $group)->where('status', 'held')->get();
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['reservation' => 'The reservation hold is unavailable.']);
        }
        $serviceId = $entry->snapshot['service']['service_id'] ?? null;
        $service = DB::table('organisation_services')->where('organisation_id', $context->organisation->getKey())->where('is_enabled', true)->where('transport_service_id', DB::table('transport_services')->where('public_id', $serviceId)->value('id'))->first();
        if ($service === null) {
            throw ValidationException::withMessages(['service' => 'The booking service is not enabled for this provider.']);
        }
        $vehicleRow = $rows->firstWhere('resource_type', 'vehicle');
        $driverRow = $rows->first(fn ($row): bool => $row->resource_type === 'workforce' && $row->resource_role === 'driver');
        if ($vehicleRow === null || $driverRow === null) {
            throw ValidationException::withMessages(['resources' => 'A confirmed allocation requires a vehicle and driver.']);
        }
        $vehicle = Vehicle::query()->where('organisation_id', $context->organisation->getKey())->findOrFail($vehicleRow->resource_id);
        $driver = WorkforceProfile::query()->where('organisation_id', $context->organisation->getKey())->findOrFail($driverRow->resource_id);
        $crewRows = $rows->where('resource_type', 'workforce')->where('resource_role', 'assistant');
        if ($rows->where('resource_type', 'vehicle')->count() !== 1 || $rows->where('resource_role', 'driver')->count() !== 1) {
            throw ValidationException::withMessages(['resources' => 'The hold must include exactly one vehicle and one driver.']);
        }
        $crewIds = $crewRows->map(fn ($row) => WorkforceProfile::query()->where('organisation_id', $context->organisation->getKey())->findOrFail($row->resource_id)->public_id)->values()->all();
        $quotationSnapshot = $entry->snapshot['quotation_snapshot'] ?? [];
        $capacityResult = $capacity->handle($context->organisation->getKey(), $service->public_id, $quotationSnapshot['inventory'] ?? [], true, $quotationSnapshot['inventory_totals']['required_equipment'] ?? []);
        $capacityCandidate = collect($capacityResult['recommendations'] ?? [])->firstWhere('vehicle_id', $vehicle->public_id);
        $manualOverride = $request->boolean('manual_capacity_override');
        $overrideReason = trim((string) $request->input('reason', ''));
        if ($capacityCandidate === null || ($capacityCandidate['status'] !== 'suitable_for_indicative_quotation' && (! $manualOverride || $overrideReason === ''))) {
            throw ValidationException::withMessages(['vehicle' => 'The selected vehicle needs a documented manual capacity assessment.']);
        }
        $result = $eligibility->handle($context, ['service_id' => $service->public_id, 'vehicle_id' => $vehicle->public_id, 'driver_id' => $driver->public_id, 'crew_ids' => $crewIds, 'starts_at' => $rows->first()->starts_at, 'ends_at' => $rows->first()->ends_at, 'collection' => $entry->snapshot['journey']['collection'] ?? [], 'delivery' => $entry->snapshot['journey']['delivery'] ?? [], 'reservation_group' => $group]);
        if (! $result['eligible']) {
            throw ValidationException::withMessages(['resources' => 'Eligibility changed: '.implode(', ', $result['reasons'])]);
        }
        DB::transaction(function () use ($entry, $context, $group, $transition, $vehicle, $driver, $crewRows, $audit, $outbox, $manualOverride, $overrideReason, $capacityCandidate): void {
            $transition->handle($context->organisation->getKey(), $group, 'confirm');
            $allocation = BookingAllocation::query()->create(['booking_id' => $entry->getKey(), 'organisation_id' => $context->organisation->getKey(), 'reservation_group' => $group, 'vehicle_id' => $vehicle->getKey(), 'driver_workforce_id' => $driver->getKey(), 'status' => 'allocated', 'allocated_by' => $context->user->getKey(), 'allocated_at' => now(), 'confirmed_at' => now(), 'capacity_manual_override' => $manualOverride && $capacityCandidate['status'] !== 'suitable_for_indicative_quotation', 'capacity_override_reason' => $manualOverride ? $overrideReason : null]);
            foreach ($crewRows as $row) {
                DB::table('booking_allocation_crew')->insert(['allocation_id' => $allocation->getKey(), 'organisation_id' => $context->organisation->getKey(), 'workforce_id' => $row->resource_id, 'created_at' => now(), 'updated_at' => now()]);
            }
            $booking = Booking::query()->whereKey($entry->getKey())->lockForUpdate()->firstOrFail();
            $booking->forceFill(['allocation_status' => 'allocated'])->save();
            BookingStatusHistory::query()->create(['booking_id' => $booking->getKey(), 'dimension' => 'allocation', 'from_status' => 'unallocated', 'to_status' => 'allocated', 'actor_user_id' => $context->user->getKey(), 'reason' => 'Confirmed reservation hold', 'metadata' => ['reservation_group' => $group], 'created_at' => now()]);
            $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'booking.resources_allocated', 'booking', $booking->public_id, null, ['allocation_id' => $allocation->public_id, 'reservation_group' => $group], null);
            $outbox->handle($booking, 'BookingResourcesAllocated.v1', ['allocation_id' => $allocation->public_id]);
        }, 3);

        return response()->json(['data' => ['group_id' => $group, 'status' => 'confirmed']])->header('Cache-Control', 'private, no-store');
    }

    public function release(Request $request, string $organisation, string $booking, string $group, OperationalPermissions $permissions, TransitionReservationGroup $transition): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.dispatch.manage'), 403);
        Booking::query()->where('provider_organisation_id', $context->organisation->getKey())->where('public_id', $booking)->firstOrFail();
        $transition->handle($context->organisation->getKey(), $group, 'release', 'Released by dispatcher');

        return response()->json(['data' => ['group_id' => $group, 'status' => 'released']])->header('Cache-Control', 'private, no-store');
    }

    private function context(Request $request): TenantContext
    { /** @var TenantContext */ return $request->attributes->get(TenantContext::class);
    }
}
