<?php

namespace App\Domains\Bookings\Changes\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Bookings\RecordBookingOutboxEvent;
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class IssueBookingChangeOrder
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly RecordBookingOutboxEvent $outbox) {}

    /** @param array<string,mixed> $data */
    public function handle(int $organisationId, string $bookingId, int $actorId, array $data, ?string $correlationId = null): array
    {
        return DB::transaction(function () use ($organisationId, $bookingId, $actorId, $data, $correlationId): array {
            $booking = Booking::query()->where('provider_organisation_id', $organisationId)->where('public_id', $bookingId)->lockForUpdate()->firstOrFail();
            if (in_array($booking->status, ['cancelled', 'completed', 'failed'], true)) {
                throw ValidationException::withMessages(['booking' => 'This booking cannot be amended.']);
            }
            $adjustment = (int) $data['adjustment_minor'] + (int) ($data['tax_adjustment_minor'] ?? 0);
            if ($adjustment < -$booking->current_total_minor || $adjustment > PHP_INT_MAX - $booking->current_total_minor) {
                throw ValidationException::withMessages(['adjustment_minor' => 'The adjustment would produce an invalid booking total.']);
            }
            $revision = (int) DB::table('booking_change_orders')->where('booking_id', $booking->getKey())->max('revision') + 1;
            $id = DB::table('booking_change_orders')->insertGetId([
                'public_id' => (string) Str::ulid(), 'organisation_id' => $organisationId, 'booking_id' => $booking->getKey(), 'revision' => $revision,
                'status' => 'issued', 'reason' => $data['reason'], 'scope_changes' => json_encode($data['scope_changes'], JSON_THROW_ON_ERROR),
                'previous_total_minor' => $booking->current_total_minor, 'adjustment_minor' => $data['adjustment_minor'], 'tax_adjustment_minor' => $data['tax_adjustment_minor'] ?? 0,
                'revised_total_minor' => $booking->current_total_minor + $adjustment, 'currency' => $booking->currency, 'proposed_by' => $actorId,
                'issued_at' => now(), 'expires_at' => $data['expires_at'] ?? now()->addDays(7), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $entry = DB::table('booking_change_orders')->where('id', $id)->first();
            $this->audit->handle($organisationId, $actorId, 'booking.change_order.issued', 'booking', $booking->public_id, null, ['change_order_id' => $entry->public_id, 'revision' => $revision, 'revised_total_minor' => $entry->revised_total_minor, 'currency' => $booking->currency], $correlationId);
            $this->outbox->handle($booking, 'BookingChangeOrderIssued.v1', ['change_order_id' => $entry->public_id, 'revision' => $revision]);
            BookingStatusHistory::query()->create(['booking_id' => $booking->getKey(), 'dimension' => 'commercial', 'from_status' => null, 'to_status' => 'change_order_issued', 'actor_user_id' => $actorId, 'reason' => $data['reason'], 'metadata' => ['change_order_id' => $entry->public_id], 'created_at' => now()]);

            return (array) $entry;
        }, 3);
    }
}
