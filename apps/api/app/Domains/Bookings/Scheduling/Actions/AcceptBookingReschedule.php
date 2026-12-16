<?php

namespace App\Domains\Bookings\Scheduling\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Bookings\RecordBookingOutboxEvent;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AcceptBookingReschedule
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly RecordBookingOutboxEvent $outbox) {}

    public function handle(string $bookingId, string $changeId, ?int $customerId, ?string $correlationId = null): array
    {
        return DB::transaction(function () use ($bookingId, $changeId, $customerId, $correlationId): array {
            $booking = Booking::query()->where('public_id', $bookingId)->lockForUpdate()->firstOrFail();
            if ($customerId !== null && (int) $booking->customer_user_id !== $customerId) {
                throw ValidationException::withMessages(['booking' => 'You cannot accept this schedule proposal.']);
            }
            $change = DB::table('booking_schedule_changes')->where('organisation_id', $booking->provider_organisation_id)->where('booking_id', $booking->getKey())->where('public_id', $changeId)->lockForUpdate()->first();
            if ($change === null) {
                throw ValidationException::withMessages(['schedule_change' => 'Schedule proposal is unavailable.']);
            }
            if ($change->status === 'accepted' || $change->status === 'confirmed') {
                return (array) $change;
            }
            if ($change->status !== 'proposed' || $change->proposed_start_at === null || $change->duration_minutes === null) {
                throw ValidationException::withMessages(['schedule_change' => 'There is no current schedule proposal to accept.']);
            }
            DB::table('booking_schedule_changes')->where('id', $change->id)->update(['status' => 'accepted', 'accepted_by' => $customerId, 'accepted_at' => now(), 'updated_at' => now()]);
            $this->audit->handle($booking->provider_organisation_id, $customerId, 'booking.reschedule.accepted', 'booking', $booking->public_id, ['status' => 'proposed'], ['status' => 'accepted', 'schedule_change_id' => $change->public_id], $correlationId);
            $this->outbox->handle($booking, 'BookingRescheduleAccepted.v1', ['schedule_change_id' => $change->public_id]);

            return (array) DB::table('booking_schedule_changes')->where('id', $change->id)->first();
        }, 3);
    }
}
