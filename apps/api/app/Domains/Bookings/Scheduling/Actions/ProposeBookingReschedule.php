<?php

namespace App\Domains\Bookings\Scheduling\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Bookings\RecordBookingOutboxEvent;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProposeBookingReschedule
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly RecordBookingOutboxEvent $outbox) {}

    public function handle(int $organisationId, string $bookingId, string $changeId, int $actorId, string $start, int $duration, ?string $correlationId = null): array
    {
        return DB::transaction(function () use ($organisationId, $bookingId, $changeId, $actorId, $start, $duration, $correlationId): array {
            $booking = Booking::query()->where('provider_organisation_id', $organisationId)->where('public_id', $bookingId)->lockForUpdate()->firstOrFail();
            $change = DB::table('booking_schedule_changes')->where('organisation_id', $organisationId)->where('booking_id', $booking->getKey())->where('public_id', $changeId)->lockForUpdate()->first();
            if ($change === null || $change->status !== 'requested' || $duration < 30 || $duration > 1440) {
                throw ValidationException::withMessages(['schedule_change' => 'This schedule request cannot receive a proposal.']);
            }
            DB::table('booking_schedule_changes')->where('id', $change->id)->update(['status' => 'proposed', 'proposed_by' => $actorId, 'proposed_start_at' => $start, 'duration_minutes' => $duration, 'updated_at' => now()]);
            $this->audit->handle($organisationId, $actorId, 'booking.reschedule.proposed', 'booking', $booking->public_id, ['status' => 'requested'], ['status' => 'proposed', 'start' => $start], $correlationId);
            $this->outbox->handle($booking, 'BookingRescheduleProposed.v1', ['schedule_change_id' => $changeId, 'proposed_start_at' => $start]);

            return (array) DB::table('booking_schedule_changes')->where('id', $change->id)->first();
        }, 3);
    }
}
