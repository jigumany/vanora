<?php

namespace App\Domains\Bookings;

use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RecordBookingOutboxEvent
{
    /** @param array<string,mixed> $details */
    public function handle(Booking $booking, string $eventType, array $details = []): void
    {
        DB::table('outbox_events')->insert([
            'id' => (string) Str::ulid(), 'event_type' => $eventType, 'aggregate_type' => 'booking',
            'aggregate_id' => $booking->public_id, 'organisation_id' => $booking->provider_organisation_id,
            'payload_version' => 1, 'payload' => json_encode(['booking_id' => $booking->public_id, 'booking_reference' => $booking->booking_reference, 'status' => $booking->status, 'fulfilment_status' => $booking->fulfilment_status, ...$details], JSON_THROW_ON_ERROR),
            'status' => 'pending', 'available_at' => now(), 'attempts' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
