<?php

namespace App\Domains\Fulfilment\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Bookings\RecordBookingOutboxEvent;
use App\Models\Booking;
use App\Models\BookingOperationalException;
use App\Models\BookingStatusHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ResolveOperationalException
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly RecordBookingOutboxEvent $outbox) {}

    public function handle(int $organisationId, string $bookingPublicId, string $exceptionPublicId, int $actorId, string $resolution, ?string $correlationId = null): BookingOperationalException
    {
        return DB::transaction(function () use ($organisationId, $bookingPublicId, $exceptionPublicId, $actorId, $resolution, $correlationId): BookingOperationalException {
            $booking = Booking::query()->where('provider_organisation_id', $organisationId)->where('public_id', $bookingPublicId)->lockForUpdate()->firstOrFail();
            $entry = BookingOperationalException::query()->where('organisation_id', $organisationId)->where('booking_id', $booking->getKey())->where('public_id', $exceptionPublicId)->lockForUpdate()->firstOrFail();
            if ($entry->status !== 'open') {
                throw ValidationException::withMessages(['exception' => 'Only open exceptions can be resolved.']);
            }
            $entry->forceFill(['status' => 'resolved', 'resolved_by' => $actorId, 'resolved_at' => now(), 'resolution_notes' => $resolution])->save();
            if (in_array($entry->category, ['failed_collection', 'failed_delivery'], true) && ! BookingOperationalException::query()->where('booking_id', $booking->getKey())->where('status', 'open')->whereIn('category', ['failed_collection', 'failed_delivery'])->exists()) {
                $nextFulfilment = $entry->category === 'failed_collection' ? 'collection_due' : 'in_transit';
                $nextBooking = $entry->category === 'failed_collection' ? 'confirmed' : 'in_progress';
                $booking->forceFill(['fulfilment_status' => $nextFulfilment, 'status' => $nextBooking])->save();
                BookingStatusHistory::query()->create(['booking_id' => $booking->getKey(), 'dimension' => 'fulfilment', 'from_status' => 'failed', 'to_status' => $nextFulfilment, 'actor_user_id' => $actorId, 'reason' => 'Operational exception resolved', 'metadata' => ['exception_id' => $entry->public_id], 'created_at' => now()]);
            }
            $this->audit->handle($organisationId, $actorId, 'booking.exception.resolved', 'booking', $booking->public_id, ['exception_id' => $entry->public_id, 'status' => 'open'], ['exception_id' => $entry->public_id, 'status' => 'resolved'], $correlationId);
            $this->outbox->handle($booking, 'BookingExceptionResolved.v1', ['exception_id' => $entry->public_id]);

            return $entry->refresh();
        }, 3);
    }
}
