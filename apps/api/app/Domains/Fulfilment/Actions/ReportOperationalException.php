<?php

namespace App\Domains\Fulfilment\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Bookings\RecordBookingOutboxEvent;
use App\Models\Booking;
use App\Models\BookingOperationalException;
use App\Models\BookingStatusHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ReportOperationalException
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly RecordBookingOutboxEvent $outbox) {}

    /** @param array{category:string,severity:string,description:string} $data */
    public function handle(int $organisationId, string $bookingPublicId, int $actorId, array $data, ?string $correlationId = null): BookingOperationalException
    {
        return DB::transaction(function () use ($organisationId, $bookingPublicId, $actorId, $data, $correlationId): BookingOperationalException {
            $booking = Booking::query()->where('provider_organisation_id', $organisationId)->where('public_id', $bookingPublicId)->lockForUpdate()->firstOrFail();
            $exception = BookingOperationalException::query()->create(['public_id' => (string) Str::ulid(), 'booking_id' => $booking->getKey(), 'organisation_id' => $organisationId, 'reported_by' => $actorId, 'category' => $data['category'], 'severity' => $data['severity'], 'status' => 'open', 'description' => $data['description'], 'reported_at' => now()]);
            if (in_array($data['category'], ['failed_collection', 'failed_delivery'], true)) {
                $previousFulfilment = $booking->fulfilment_status;
                $eventType = $data['category'] === 'failed_collection' ? 'collection_failed' : 'delivery_failed';
                $allocation = $booking->allocations()->where('status', 'allocated')->first();
                $booking->fulfilmentEvents()->create([
                    'public_id' => (string) Str::ulid(),
                    'organisation_id' => $organisationId,
                    'allocation_id' => $allocation?->getKey(),
                    'actor_user_id' => $actorId,
                    'event_type' => $eventType,
                    'status' => 'recorded',
                    'occurred_at' => now(),
                    'recorded_at' => now(),
                    'notes' => $data['description'],
                    'details' => ['exception_id' => $exception->public_id],
                ]);
                $booking->forceFill(['fulfilment_status' => 'failed'])->save();
                BookingStatusHistory::query()->create(['booking_id' => $booking->getKey(), 'dimension' => 'fulfilment', 'from_status' => $previousFulfilment, 'to_status' => 'failed', 'actor_user_id' => $actorId, 'reason' => $eventType, 'metadata' => ['exception_id' => $exception->public_id], 'created_at' => now()]);
            }
            $this->audit->handle($organisationId, $actorId, 'booking.exception.reported', 'booking', $booking->public_id, null, ['exception_id' => $exception->public_id, 'category' => $exception->category, 'severity' => $exception->severity], $correlationId);
            $this->outbox->handle($booking, 'BookingExceptionReported.v1', ['exception_id' => $exception->public_id, 'category' => $exception->category, 'severity' => $exception->severity]);

            return $exception;
        }, 3);
    }
}
