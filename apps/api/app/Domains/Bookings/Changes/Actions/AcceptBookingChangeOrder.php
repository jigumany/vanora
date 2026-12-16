<?php

namespace App\Domains\Bookings\Changes\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Bookings\RecordBookingOutboxEvent;
use App\Domains\Payments\RefreshBookingPaymentStatus;
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AcceptBookingChangeOrder
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly RecordBookingOutboxEvent $outbox, private readonly RefreshBookingPaymentStatus $paymentStatus) {}

    public function handle(string $bookingId, string $changeOrderId, ?int $customerId, bool $verifiedGuest, ?string $correlationId = null): array
    {
        $result = DB::transaction(function () use ($bookingId, $changeOrderId, $customerId, $verifiedGuest, $correlationId): array {
            $booking = Booking::query()->where('public_id', $bookingId)->lockForUpdate()->firstOrFail();
            if ($customerId !== null && (int) $booking->customer_user_id !== $customerId) {
                throw ValidationException::withMessages(['customer' => 'This customer cannot accept changes for the booking.']);
            }
            if ($customerId === null && (! $verifiedGuest || $booking->customer_user_id !== null)) {
                throw ValidationException::withMessages(['customer' => 'Verified guest access is required.']);
            }
            $entry = DB::table('booking_change_orders')->where('organisation_id', $booking->provider_organisation_id)->where('booking_id', $booking->getKey())->where('public_id', $changeOrderId)->lockForUpdate()->first();
            if ($entry === null) {
                throw ValidationException::withMessages(['change_order' => 'Change order is unavailable.']);
            }
            if ($entry->status === 'accepted') {
                return (array) $entry;
            }
            if ($entry->status === 'issued' && $entry->expires_at !== null && $entry->expires_at <= now()) {
                DB::table('booking_change_orders')->where('id', $entry->id)->update(['status' => 'expired', 'updated_at' => now()]);

                return ['expired' => true];
            }
            if ($entry->status !== 'issued') {
                throw ValidationException::withMessages(['change_order' => 'This change order is not available for acceptance.']);
            }
            if (in_array($booking->status, ['cancelled', 'completed', 'failed'], true) || (int) $booking->current_total_minor !== (int) $entry->previous_total_minor) {
                throw ValidationException::withMessages(['change_order' => 'The booking changed after this proposal was issued. Request an updated proposal.']);
            }
            DB::table('booking_change_orders')->where('id', $entry->id)->update(['status' => 'accepted', 'accepted_by' => $customerId, 'accepted_at' => now(), 'updated_at' => now()]);
            $booking->forceFill(['current_total_minor' => $entry->revised_total_minor])->save();
            $this->paymentStatus->handle($booking->refresh());
            BookingStatusHistory::query()->create(['booking_id' => $booking->getKey(), 'dimension' => 'commercial', 'from_status' => 'change_order_issued', 'to_status' => 'change_order_accepted', 'actor_user_id' => $customerId, 'reason' => 'Customer accepted change order', 'metadata' => ['change_order_id' => $entry->public_id, 'previous_total_minor' => $entry->previous_total_minor, 'revised_total_minor' => $entry->revised_total_minor], 'created_at' => now()]);
            $this->audit->handle($booking->provider_organisation_id, $customerId, 'booking.change_order.accepted', 'booking', $booking->public_id, ['current_total_minor' => $entry->previous_total_minor], ['current_total_minor' => $entry->revised_total_minor, 'change_order_id' => $entry->public_id], $correlationId);
            $this->outbox->handle($booking, 'BookingChangeOrderAccepted.v1', ['change_order_id' => $entry->public_id, 'current_total_minor' => $entry->revised_total_minor]);

            return (array) DB::table('booking_change_orders')->where('id', $entry->id)->first();
        }, 3);
        if (($result['expired'] ?? false) === true) {
            throw ValidationException::withMessages(['change_order' => 'This change order has expired.']);
        }

        return $result;
    }
}
