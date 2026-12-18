<?php

namespace App\Domains\Payments\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Bookings\RecordBookingOutboxEvent;
use App\Domains\Payments\RefreshBookingPaymentStatus;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordFinancialEntry
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly RecordBookingOutboxEvent $outbox, private readonly RefreshBookingPaymentStatus $refreshStatus) {}

    public function handle(int $org, string $bookingId, int $actor, array $data, ?string $correlation = null): array
    {
        return DB::transaction(function () use ($org, $bookingId, $actor, $data, $correlation): array {
            $b = Booking::query()->where('provider_organisation_id', $org)->where('public_id', $bookingId)->lockForUpdate()->firstOrFail();
            $existing = DB::table('booking_financial_entries')->where('organisation_id', $org)->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                if ((int) $existing->booking_id !== $b->id) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This key is already associated with another booking.']);
                }

                return (array) $existing;
            }
            if ($data['currency'] !== $b->currency) {
                throw ValidationException::withMessages(['currency' => 'Currency must match the booking agreement.']);
            }
            $kind = $data['kind'];
            $related = null;
            if (isset($data['related_entry_id'])) {
                $related = DB::table('booking_financial_entries')->where('organisation_id', $org)->where('booking_id', $b->id)->where('public_id', $data['related_entry_id'])->lockForUpdate()->first();
                if (! $related) {
                    throw ValidationException::withMessages(['related_entry_id' => 'Related financial entry is unavailable.']);
                }
            }
            if (in_array($kind, ['refund_obligation', 'refund_paid', 'correction'], true) && ! $related) {
                throw ValidationException::withMessages(['related_entry_id' => 'A related payment entry is required.']);
            }
            if ($kind === 'payment' && $related) {
                throw ValidationException::withMessages(['related_entry_id' => 'Payments cannot reference another financial entry.']);
            }
            if ($kind === 'refund_paid' && ($related->kind !== 'refund_obligation' || $related->status !== 'pending')) {
                throw ValidationException::withMessages(['related_entry_id' => 'Only a pending refund obligation can be marked paid.']);
            }
            if ($kind === 'correction' && $related->kind !== 'payment') {
                throw ValidationException::withMessages(['related_entry_id' => 'Corrections must reference a payment.']);
            }
            if ($kind === 'correction') {
                $corrected = (int) DB::table('booking_financial_entries')->where('related_entry_id', $related->id)->where('kind', 'correction')->where('status', 'confirmed')->sum('amount_minor');
                if ($corrected + $data['amount_minor'] > $related->amount_minor) {
                    throw ValidationException::withMessages(['amount_minor' => 'Corrections cannot exceed the original payment.']);
                }
            }
            if ($kind === 'refund_obligation') {
                $paymentId = $related->id;
                if ($related->kind !== 'payment' || $related->status !== 'confirmed') {
                    throw ValidationException::withMessages(['related_entry_id' => 'Refund obligations must refer to a confirmed payment.']);
                }$already = (int) DB::table('booking_financial_entries')->where('related_entry_id', $paymentId)->whereIn('kind', ['refund_obligation', 'correction'])->whereIn('status', ['pending', 'confirmed'])->sum('amount_minor');
                if ($already + $data['amount_minor'] > $related->amount_minor) {
                    throw ValidationException::withMessages(['amount_minor' => 'Refund obligations and corrections cannot exceed the original payment.']);
                }
            }
            if ($kind === 'refund_paid') {
                $already = (int) DB::table('booking_financial_entries')->where('related_entry_id', $related->id)->where('kind', 'refund_paid')->where('status', 'confirmed')->sum('amount_minor');
                if ($already + $data['amount_minor'] > $related->amount_minor) {
                    throw ValidationException::withMessages(['amount_minor' => 'Refunded amount cannot exceed the obligation.']);
                }
            }
            $entry = ['public_id' => (string) Str::ulid(), 'organisation_id' => $org, 'booking_id' => $b->id, 'related_entry_id' => $related?->id, 'kind' => $kind, 'status' => $kind === 'refund_obligation' ? 'pending' : 'confirmed', 'amount_minor' => $data['amount_minor'], 'currency' => $data['currency'], 'method' => $data['method'] ?? null, 'external_reference' => $data['external_reference'] ?? null, 'idempotency_key' => $data['idempotency_key'], 'reason' => $data['reason'], 'notes' => $data['notes'] ?? null, 'occurred_at' => $data['occurred_at'], 'recorded_by' => $actor, 'created_at' => now(), 'updated_at' => now()];
            DB::table('booking_financial_entries')->insert($entry);
            $this->refreshStatus->handle($b);
            $this->audit->handle($org, $actor, 'booking.financial_entry.recorded', 'booking', $b->public_id, null, ['kind' => $kind, 'amount_minor' => $data['amount_minor'], 'currency' => $data['currency'], 'entry_id' => $entry['public_id']], $correlation);
            $this->outbox->handle($b, 'BookingFinancialEntryRecorded.v1', [
                'kind' => $kind, 'entry_id' => $entry['public_id'], 'amount_minor' => $data['amount_minor'], 'currency' => $data['currency'],
            ]);

            return $entry;
        }, 3);
    }
}
