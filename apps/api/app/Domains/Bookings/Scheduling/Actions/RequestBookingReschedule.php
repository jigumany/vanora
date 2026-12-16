<?php

namespace App\Domains\Bookings\Scheduling\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Bookings\RecordBookingOutboxEvent;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RequestBookingReschedule
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly RecordBookingOutboxEvent $outbox) {}

    public function handle(string $bookingId, ?int $customerId, string $requestedStart, string $reason, ?string $correlationId = null): array
    {
        return DB::transaction(function () use ($bookingId, $customerId, $requestedStart, $reason, $correlationId): array {
            $booking = Booking::query()->where('public_id', $bookingId)->lockForUpdate()->firstOrFail();
            if ($customerId !== null && (int) $booking->customer_user_id !== $customerId) {
                throw ValidationException::withMessages(['booking' => 'You cannot request a schedule change for this booking.']);
            }
            if (in_array($booking->status, ['cancelled', 'completed', 'failed'], true) || in_array($booking->fulfilment_status, ['collected', 'in_transit', 'delivery_due', 'delivered'], true)) {
                throw ValidationException::withMessages(['booking' => 'Transport cannot be rescheduled while completed, cancelled or in custody.']);
            }
            DB::table('booking_schedule_changes')->where('booking_id', $booking->getKey())->whereIn('status', ['requested', 'proposed', 'accepted'])->update(['status' => 'withdrawn', 'updated_at' => now()]);
            $id = DB::table('booking_schedule_changes')->insertGetId(['public_id' => (string) Str::ulid(), 'organisation_id' => $booking->provider_organisation_id, 'booking_id' => $booking->getKey(), 'requested_by' => $customerId, 'requested_start_at' => $requestedStart, 'status' => 'requested', 'reason' => $reason, 'created_at' => now(), 'updated_at' => now()]);
            $entry = (array) DB::table('booking_schedule_changes')->where('id', $id)->first();
            $this->audit->handle($booking->provider_organisation_id, $customerId, 'booking.reschedule.requested', 'booking', $booking->public_id, null, ['schedule_change_id' => $entry['public_id'], 'requested_start_at' => $requestedStart], $correlationId);
            $this->outbox->handle($booking, 'BookingRescheduleRequested.v1', ['schedule_change_id' => $entry['public_id']]);

            return $entry;
        }, 3);
    }
}
