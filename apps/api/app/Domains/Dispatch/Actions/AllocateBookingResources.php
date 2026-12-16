<?php

namespace App\Domains\Dispatch\Actions;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Bookings\RecordBookingOutboxEvent;
use App\Domains\Capacity\RecommendVehicles;
use App\Domains\Eligibility\CheckOperationalEligibility;
use App\Domains\Reservations\Actions\ReserveResources;
use App\Domains\Reservations\Actions\TransitionReservationGroup;
use App\Models\Booking;
use App\Models\BookingAllocation;
use App\Models\BookingStatusHistory;
use App\Models\OrganisationService;
use App\Models\Vehicle;
use App\Models\WorkforceProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AllocateBookingResources
{
    public function __construct(private readonly CheckOperationalEligibility $eligibility, private readonly RecommendVehicles $capacity, private readonly ReserveResources $reservations, private readonly TransitionReservationGroup $transition, private readonly RecordAuditEvent $audit, private readonly RecordBookingOutboxEvent $outbox) {}

    /** @param list<string> $assistantIds */
    public function handle(TenantContext $context, string $bookingPublicId, string $vehiclePublicId, string $driverPublicId, array $assistantIds, ?string $reason, bool $manualCapacityOverride = false, ?string $correlationId = null): BookingAllocation
    {
        return DB::transaction(function () use ($context, $bookingPublicId, $vehiclePublicId, $driverPublicId, $assistantIds, $reason, $manualCapacityOverride, $correlationId): BookingAllocation {
            $orgId = $context->organisation->getKey();
            $booking = Booking::query()->where('provider_organisation_id', $orgId)->where('public_id', $bookingPublicId)->lockForUpdate()->firstOrFail();
            if ($booking->confirmed_start_at === null || $booking->confirmed_end_at === null || $booking->operational_start_at === null || $booking->operational_end_at === null || in_array($booking->status, ['cancelled', 'completed', 'failed'], true)) {
                throw ValidationException::withMessages(['booking' => 'Confirm an operational schedule before allocating resources.']);
            }
            $vehicle = Vehicle::query()->where('organisation_id', $orgId)->where('public_id', $vehiclePublicId)->firstOrFail();
            $driver = WorkforceProfile::query()->where('organisation_id', $orgId)->where('public_id', $driverPublicId)->firstOrFail();
            $assistants = WorkforceProfile::query()->where('organisation_id', $orgId)->whereIn('public_id', $assistantIds)->get();
            if ($assistants->count() !== count(array_unique($assistantIds)) || $assistants->contains('id', $driver->getKey())) {
                throw ValidationException::withMessages(['assistants' => 'Every assistant must be a distinct workforce profile other than the driver.']);
            }
            $serviceId = $booking->snapshot['service']['service_id'] ?? null;
            $service = OrganisationService::query()->where('organisation_id', $orgId)->whereHas('transportService', fn ($query) => $query->where('public_id', $serviceId))->firstOrFail();
            $quotationSnapshot = $booking->snapshot['quotation_snapshot'] ?? [];
            $recommendations = $this->capacity->handle($orgId, $service->public_id, $quotationSnapshot['inventory'] ?? [], true, $quotationSnapshot['inventory_totals']['required_equipment'] ?? []);
            $capacityCandidate = collect($recommendations['recommendations'] ?? [])->firstWhere('vehicle_id', $vehicle->public_id);
            if ($capacityCandidate === null || ($capacityCandidate['status'] !== 'suitable_for_indicative_quotation' && (! $manualCapacityOverride || trim((string) $reason) === ''))) {
                throw ValidationException::withMessages(['vehicle' => 'The selected vehicle is unsuitable or requires a documented manual capacity assessment.']);
            }
            $eligibility = $this->eligibility->handle($context, [
                'service_id' => $service->public_id, 'vehicle_id' => $vehicle->public_id, 'driver_id' => $driver->public_id,
                'crew_ids' => $assistants->pluck('public_id')->all(), 'starts_at' => $booking->operational_start_at->toISOString(), 'ends_at' => $booking->operational_end_at->toISOString(),
                'collection' => $booking->snapshot['journey']['collection'] ?? [], 'delivery' => $booking->snapshot['journey']['delivery'] ?? [],
            ]);
            if (! $eligibility['eligible']) {
                throw ValidationException::withMessages(['resources' => 'Selected resources are not eligible: '.implode(', ', $eligibility['reasons'])]);
            }

            $oldAllocations = BookingAllocation::query()->where('organisation_id', $orgId)->where('booking_id', $booking->getKey())->where('status', 'allocated')->lockForUpdate()->get();
            foreach ($oldAllocations as $old) {
                if ($old->reservation_group !== null) {
                    $this->transition->handle($orgId, $old->reservation_group, 'release', 'Reassigned by dispatcher');
                }
                $old->forceFill(['status' => 'reassigned', 'released_at' => now(), 'reassignment_reason' => $reason])->save();
            }

            $resourceIds = [['type' => 'vehicle', 'id' => $vehicle->getKey()], ['type' => 'workforce', 'role' => 'driver', 'id' => $driver->getKey()]];
            foreach ($assistants as $assistant) {
                $resourceIds[] = ['type' => 'workforce', 'role' => 'assistant', 'id' => $assistant->getKey()];
            }
            $reservationIds = $this->reservations->handle($orgId, $booking->getKey(), $resourceIds, $booking->operational_start_at, $booking->operational_end_at, $context->user->getKey(), true);
            $group = DB::table('resource_reservations')->whereIn('id', $reservationIds)->value('reservation_group');
            if (! is_string($group)) {
                throw new \LogicException('Reservation group was not created.');
            }
            $this->transition->handle($orgId, $group, 'confirm');
            $allocation = BookingAllocation::query()->create([
                'booking_id' => $booking->getKey(), 'organisation_id' => $orgId, 'reservation_group' => $group,
                'vehicle_id' => $vehicle->getKey(), 'driver_workforce_id' => $driver->getKey(), 'status' => 'allocated',
                'allocated_by' => $context->user->getKey(), 'allocated_at' => now(), 'confirmed_at' => now(), 'reassignment_reason' => $reason, 'capacity_manual_override' => $manualCapacityOverride && $capacityCandidate['status'] !== 'suitable_for_indicative_quotation', 'capacity_override_reason' => $manualCapacityOverride ? $reason : null,
            ]);
            foreach ($assistants as $assistant) {
                DB::table('booking_allocation_crew')->insert(['allocation_id' => $allocation->getKey(), 'organisation_id' => $orgId, 'workforce_id' => $assistant->getKey(), 'created_at' => now(), 'updated_at' => now()]);
            }
            $booking->forceFill(['allocation_status' => 'allocated'])->save();
            BookingStatusHistory::query()->create(['booking_id' => $booking->getKey(), 'dimension' => 'allocation', 'from_status' => $oldAllocations->isNotEmpty() ? 'allocated' : 'unallocated', 'to_status' => 'allocated', 'actor_user_id' => $context->user->getKey(), 'reason' => $reason ?? 'Manual resource allocation', 'metadata' => ['allocation_id' => $allocation->public_id, 'reservation_group' => $group], 'created_at' => now()]);
            $this->audit->handle($orgId, $context->user->getKey(), 'booking.resources_allocated', 'booking', $booking->public_id, null, ['vehicle_id' => $vehicle->public_id, 'driver_id' => $driver->public_id, 'assistant_ids' => $assistants->pluck('public_id')->all()], $correlationId);
            $this->outbox->handle($booking, 'BookingResourcesAllocated.v1', ['allocation_id' => $allocation->public_id]);

            return $allocation->load(['vehicle', 'driver', 'crew']);
        }, 3);
    }
}
