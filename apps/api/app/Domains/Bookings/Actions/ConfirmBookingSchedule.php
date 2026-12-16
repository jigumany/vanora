<?php

namespace App\Domains\Bookings\Actions;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Bookings\RecordBookingOutboxEvent;
use App\Domains\Dispatch\Actions\AllocateBookingResources;
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ConfirmBookingSchedule
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly RecordBookingOutboxEvent $outbox, private readonly AllocateBookingResources $allocate) {}

    public function handle(TenantContext $context, string $bookingPublicId, CarbonImmutable $collectionStart, CarbonImmutable $operationalStart, int $durationMinutes, int $collectionWindowMinutes, ?CarbonImmutable $estimatedDeliveryStart, ?CarbonImmutable $estimatedDeliveryEnd, ?string $correlationId = null): Booking
    {
        if ($durationMinutes < 30 || $durationMinutes > 1440 || $collectionWindowMinutes < 15 || $collectionWindowMinutes > 480 || $collectionStart->lessThanOrEqualTo(now()->utc()) || $operationalStart->greaterThan($collectionStart)) {
            throw ValidationException::withMessages(['schedule' => 'A future collection window and a complete operational interval between 30 minutes and 24 hours are required.']);
        }

        return DB::transaction(function () use ($context, $bookingPublicId, $collectionStart, $operationalStart, $durationMinutes, $collectionWindowMinutes, $estimatedDeliveryStart, $estimatedDeliveryEnd, $correlationId): Booking {
            $organisationId = $context->organisation->getKey();
            $actorId = $context->user->getKey();
            $booking = Booking::query()->where('provider_organisation_id', $organisationId)->where('public_id', $bookingPublicId)->lockForUpdate()->firstOrFail();
            if (in_array($booking->status, ['cancelled', 'completed', 'failed'], true)) {
                throw ValidationException::withMessages(['booking' => 'This booking cannot be scheduled in its current state.']);
            }
            $scheduleChange = null;
            if ($booking->confirmed_start_at !== null && $booking->confirmed_start_at->timestamp !== $collectionStart->utc()->timestamp) {
                $scheduleChange = DB::table('booking_schedule_changes')->where('organisation_id', $organisationId)->where('booking_id', $booking->getKey())->where('status', 'accepted')->where('proposed_start_at', $collectionStart->utc())->lockForUpdate()->first();
                if ($scheduleChange === null) {
                    throw ValidationException::withMessages(['schedule' => 'Customer acceptance of the proposed reschedule is required.']);
                }
            }
            $collectionEnd = $collectionStart->utc()->addMinutes($collectionWindowMinutes);
            $operationalEnd = $operationalStart->utc()->addMinutes($durationMinutes);
            if ($operationalEnd->lessThan($collectionEnd)) {
                throw ValidationException::withMessages(['operational_end_at' => 'The reserved interval must cover the confirmed collection window.']);
            }
            if (($estimatedDeliveryStart === null) !== ($estimatedDeliveryEnd === null) || ($estimatedDeliveryStart !== null && $estimatedDeliveryEnd?->lessThanOrEqualTo($estimatedDeliveryStart))) {
                throw ValidationException::withMessages(['estimated_delivery' => 'Provide a complete estimated delivery window.']);
            }
            $old = ['collection_start' => $booking->confirmed_start_at?->toISOString(), 'collection_end' => $booking->confirmed_end_at?->toISOString(), 'operational_start' => $booking->operational_start_at?->toISOString(), 'operational_end' => $booking->operational_end_at?->toISOString()];
            $previousStatus = $booking->status;
            $booking->forceFill(['confirmed_start_at' => $collectionStart->utc(), 'confirmed_end_at' => $collectionEnd, 'operational_start_at' => $operationalStart->utc(), 'operational_end_at' => $operationalEnd, 'estimated_delivery_start_at' => $estimatedDeliveryStart?->utc(), 'estimated_delivery_end_at' => $estimatedDeliveryEnd?->utc(), 'confirmed_at' => now()->utc(), 'status' => 'confirmed'])->save();
            $currentAllocation = DB::table('booking_allocations')->where('organisation_id', $organisationId)->where('booking_id', $booking->getKey())->where('status', 'allocated')->orderByDesc('id')->first();
            if ($currentAllocation !== null) {
                $driver = DB::table('workforce_profiles')->where('id', $currentAllocation->driver_workforce_id)->where('organisation_id', $organisationId)->first();
                $vehicle = DB::table('vehicles')->where('id', $currentAllocation->vehicle_id)->where('organisation_id', $organisationId)->first();
                if ($driver === null || $vehicle === null) {
                    throw ValidationException::withMessages(['allocation' => 'Current allocated resources are no longer available.']);
                }
                $assistantIds = DB::table('booking_allocation_crew')->where('allocation_id', $currentAllocation->id)->where('organisation_id', $organisationId)->join('workforce_profiles', 'workforce_profiles.id', '=', 'booking_allocation_crew.workforce_id')->pluck('workforce_profiles.public_id')->all();
                $this->allocate->handle($context, $bookingPublicId, $vehicle->public_id, $driver->public_id, $assistantIds, 'Resources revalidated for the updated schedule', (bool) $currentAllocation->capacity_manual_override, $correlationId);
            }
            if ($scheduleChange !== null) {
                DB::table('booking_schedule_changes')->where('id', $scheduleChange->id)->update(['status' => 'confirmed', 'confirmed_at' => now(), 'updated_at' => now()]);
            }
            BookingStatusHistory::query()->create(['booking_id' => $booking->getKey(), 'dimension' => 'booking', 'from_status' => $previousStatus, 'to_status' => 'confirmed', 'actor_user_id' => $actorId, 'reason' => $old['collection_start'] ? 'Rescheduled' : 'Schedule confirmed', 'metadata' => ['previous' => $old, 'duration_minutes' => $durationMinutes, 'collection_window_minutes' => $collectionWindowMinutes], 'created_at' => now()]);
            $this->audit->handle($organisationId, $actorId, 'booking.schedule_confirmed', 'booking', $booking->public_id, $old, ['collection_start' => $collectionStart->utc()->toISOString(), 'collection_end' => $collectionEnd->toISOString(), 'operational_start' => $operationalStart->utc()->toISOString(), 'operational_end' => $operationalEnd->toISOString()], $correlationId);
            $this->outbox->handle($booking, 'BookingScheduleConfirmed.v1', ['confirmed_start_at' => $collectionStart->utc()->toISOString(), 'confirmed_end_at' => $collectionEnd->toISOString(), 'operational_start_at' => $operationalStart->utc()->toISOString(), 'operational_end_at' => $operationalEnd->toISOString()]);

            return $booking->refresh();
        }, 3);
    }
}
