<?php

namespace App\Domains\Payments;

use App\Models\Booking;
use Illuminate\Support\Facades\DB;

final class RefreshBookingPaymentStatus
{
    public function handle(Booking $booking): string
    {
        $entries = DB::table('booking_financial_entries')->where('booking_id', $booking->getKey())->get();
        $paid = (int) $entries->where('kind', 'payment')->where('status', 'confirmed')->sum('amount_minor');
        $corrected = (int) $entries->where('kind', 'correction')->where('status', 'confirmed')->sum('amount_minor');
        $refunded = (int) $entries->where('kind', 'refund_paid')->where('status', 'confirmed')->sum('amount_minor');
        $net = max(0, $paid - $corrected - $refunded);
        $obligations = $entries->where('kind', 'refund_obligation')->where('status', 'pending');
        $pendingRefund = 0;
        foreach ($obligations as $obligation) {
            $pendingRefund += max(0, (int) $obligation->amount_minor - (int) $entries->where('kind', 'refund_paid')->where('related_entry_id', $obligation->id)->where('status', 'confirmed')->sum('amount_minor'));
        }

        $status = match (true) {
            $pendingRefund > 0 => 'refund_pending',
            $booking->status === 'cancelled' && $net === 0 && $refunded > 0 => 'refunded',
            $net === 0 => 'unpaid',
            $net < $booking->current_total_minor => 'partially_paid',
            $net === $booking->current_total_minor => 'paid',
            default => 'overpaid',
        };
        $booking->forceFill(['payment_status' => $status])->save();

        return $status;
    }
}
