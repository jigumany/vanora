<?php

namespace App\Domains\Bookings\Cancellation\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Bookings\RecordBookingOutboxEvent;
use App\Domains\Payments\RefreshBookingPaymentStatus;
use App\Domains\Reservations\Actions\TransitionReservationGroup;
use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\BookingStatusHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CancelBooking
{
    public function __construct(private readonly TransitionReservationGroup $reservations, private readonly RecordAuditEvent $audit, private readonly RecordBookingOutboxEvent $outbox, private readonly RefreshBookingPaymentStatus $paymentStatus) {}

    public function handle(string $bookingPublicId, ?int $actorId, string $actingParty, string $reason, ?string $correlationId = null, ?int $expectedOrganisationId = null): BookingCancellation
    {
        return DB::transaction(function () use ($bookingPublicId, $actorId, $actingParty, $reason, $correlationId, $expectedOrganisationId): BookingCancellation {
            $booking = Booking::query()->where('public_id', $bookingPublicId)->when($expectedOrganisationId !== null, fn ($query) => $query->where('provider_organisation_id', $expectedOrganisationId))->lockForUpdate()->firstOrFail();
            $existing = BookingCancellation::query()->where('booking_id', $booking->getKey())->first();
            if ($existing !== null) {
                return $existing;
            }
            if (in_array($booking->status, ['completed', 'cancelled'], true)) {
                throw ValidationException::withMessages(['booking' => 'This booking cannot be cancelled in its current state.']);
            }
            if (in_array($booking->fulfilment_status, ['collected', 'in_transit', 'delivery_due', 'delivered'], true)) {
                throw ValidationException::withMessages(['booking' => 'Goods are in custody. Resolve the transport exception instead of cancelling.']);
            }
            if (DB::table('booking_operational_exceptions')->where('booking_id', $booking->getKey())->where('status', 'open')->where('category', 'failed_collection')->exists() && $actingParty !== 'provider') {
                throw ValidationException::withMessages(['booking' => 'A provider must resolve failed collection before cancelling.']);
            }
            $previous = $booking->status;
            $cancellation = BookingCancellation::query()->create(['public_id' => (string) Str::ulid(), 'organisation_id' => $booking->provider_organisation_id, 'booking_id' => $booking->getKey(), 'actor_user_id' => $actorId, 'acting_party' => $actingParty, 'reason' => $reason, 'previous_status' => $previous, 'cancellation_charge_minor' => 0, 'policy_basis' => 'no_automatic_penalty', 'cancelled_at' => now()]);
            $allocations = DB::table('booking_allocations')->where('organisation_id', $booking->provider_organisation_id)->where('booking_id', $booking->getKey())->where('status', 'allocated')->lockForUpdate()->get();
            foreach ($allocations as $allocation) {
                if (is_string($allocation->reservation_group)) {
                    $this->reservations->handle($booking->provider_organisation_id, $allocation->reservation_group, 'release', 'Booking cancelled');
                }
                DB::table('booking_allocations')->where('id', $allocation->id)->update(['status' => 'cancelled', 'released_at' => now(), 'updated_at' => now()]);
            }
            $booking->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'allocation_status' => $allocations->isNotEmpty() ? 'released' : $booking->allocation_status])->save();
            $this->createRefundObligation($booking, $actorId, $reason);
            $this->paymentStatus->handle($booking->refresh());
            BookingStatusHistory::query()->create(['booking_id' => $booking->getKey(), 'dimension' => 'booking', 'from_status' => $previous, 'to_status' => 'cancelled', 'actor_user_id' => $actorId, 'reason' => $reason, 'metadata' => ['cancellation_id' => $cancellation->public_id, 'policy_basis' => 'no_automatic_penalty'], 'created_at' => now()]);
            $this->audit->handle($booking->provider_organisation_id, $actorId, 'booking.cancelled', 'booking', $booking->public_id, ['status' => $previous], ['status' => 'cancelled', 'cancellation_id' => $cancellation->public_id, 'charge_minor' => $cancellation->cancellation_charge_minor], $correlationId);
            $this->outbox->handle($booking, 'BookingCancelled.v1', ['cancellation_id' => $cancellation->public_id]);

            return $cancellation->refresh();
        }, 3);
    }

    private function createRefundObligation(Booking $booking, ?int $actorId, string $reason): void
    {
        $recorder = $actorId ?? DB::table('organisations')->where('id', $booking->provider_organisation_id)->value('created_by');
        if (! is_int($recorder) && ! ctype_digit((string) $recorder)) {
            throw new \LogicException('A provider operator is required to record the refund obligation.');
        }
        $payments = DB::table('booking_financial_entries')->where('booking_id', $booking->getKey())->where('kind', 'payment')->where('status', 'confirmed')->orderBy('id')->get();
        foreach ($payments as $payment) {
            $corrected = (int) DB::table('booking_financial_entries')->where('related_entry_id', $payment->id)->where('kind', 'correction')->where('status', 'confirmed')->sum('amount_minor');
            $obligations = DB::table('booking_financial_entries')->where('related_entry_id', $payment->id)->where('kind', 'refund_obligation')->where('status', 'pending')->get();
            $pending = (int) $obligations->sum('amount_minor');
            $refunded = (int) DB::table('booking_financial_entries')->whereIn('related_entry_id', $obligations->pluck('id'))->where('kind', 'refund_paid')->where('status', 'confirmed')->sum('amount_minor');
            $amount = max(0, (int) $payment->amount_minor - $corrected - $pending - $refunded);
            if ($amount === 0) {
                continue;
            }
            DB::table('booking_financial_entries')->insert(['public_id' => (string) Str::ulid(), 'organisation_id' => $booking->provider_organisation_id, 'booking_id' => $booking->getKey(), 'related_entry_id' => $payment->id, 'kind' => 'refund_obligation', 'status' => 'pending', 'amount_minor' => $amount, 'currency' => $booking->currency, 'idempotency_key' => 'cancel-'.$booking->public_id.'-'.$payment->id, 'reason' => 'Refund obligation following booking cancellation: '.$reason, 'occurred_at' => now(), 'recorded_by' => (int) $recorder, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
