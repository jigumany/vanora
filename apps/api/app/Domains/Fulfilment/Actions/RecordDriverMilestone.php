<?php

namespace App\Domains\Fulfilment\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Bookings\RecordBookingOutboxEvent;
use App\Domains\Reservations\Actions\TransitionReservationGroup;
use App\Models\Booking;
use App\Models\BookingFulfilmentEvent;
use App\Models\BookingStatusHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordDriverMilestone
{
    public function __construct(private readonly TransitionReservationGroup $reservations, private readonly RecordAuditEvent $audit, private readonly RecordBookingOutboxEvent $outbox) {}

    /** @param array{notes?:string|null,recipient_name?:string|null,confirmation_method?:string|null} $data */
    public function handle(int $organisationId, string $bookingPublicId, int $actorId, string $action, array $data, ?string $correlationId = null): Booking
    {
        $transitions = ['start' => ['confirmed', 'collection_due', 'job_started'], 'collection_confirm' => ['collection_due', 'collected', 'collection_confirmed'], 'transit' => ['collected', 'in_transit', 'in_transit'], 'delivery_confirm' => ['in_transit', 'delivered', 'delivery_confirmed'], 'complete' => ['delivered', 'delivered', 'completed']];
        if (! isset($transitions[$action])) {
            throw ValidationException::withMessages(['action' => 'Unsupported transport milestone.']);
        }

        return DB::transaction(function () use ($organisationId, $bookingPublicId, $actorId, $action, $data, $correlationId, $transitions): Booking {
            $booking = Booking::query()->where('provider_organisation_id', $organisationId)->where('public_id', $bookingPublicId)->lockForUpdate()->firstOrFail();
            $allocation = DB::table('booking_allocations')->where('organisation_id', $organisationId)->where('booking_id', $booking->getKey())->where('status', 'allocated')->lockForUpdate()->first();
            if ($allocation === null) {
                throw ValidationException::withMessages(['allocation' => 'An active allocation is required for fulfilment.']);
            }
            [$required, $next, $event] = $transitions[$action];
            if ($action === 'delivery_confirm' && trim((string) ($data['recipient_name'] ?? '')) === '') {
                throw ValidationException::withMessages(['recipient_name' => 'Record the recipient or report the delivery exception.']);
            }
            if ($booking->fulfilment_status === $next && BookingFulfilmentEvent::query()->where('booking_id', $booking->getKey())->where('event_type', $event)->exists()) {
                return $booking->load('stops');
            }
            if ($booking->status !== $required && $booking->fulfilment_status !== $required) {
                throw ValidationException::withMessages(['action' => 'This milestone is not valid for the current booking state.']);
            }
            if ($action === 'start') {
                $booking->forceFill(['status' => 'in_progress', 'fulfilment_status' => 'collection_due'])->save();
            } elseif ($action === 'complete') {
                if (DB::table('booking_operational_exceptions')->where('booking_id', $booking->getKey())->where('status', 'open')->exists()) {
                    throw ValidationException::withMessages(['booking' => 'Resolve all open operational exceptions before completion.']);
                }
                $booking->forceFill(['status' => 'completed', 'fulfilment_status' => 'delivered', 'allocation_status' => 'released'])->save();
                if (is_string($allocation->reservation_group)) {
                    $this->reservations->handle($organisationId, $allocation->reservation_group, 'release', 'Transport completed');
                }
                DB::table('booking_allocations')->where('id', $allocation->id)->update(['status' => 'completed', 'released_at' => now(), 'updated_at' => now()]);
            } elseif ($action === 'collection_confirm') {
                $booking->forceFill(['fulfilment_status' => $next, 'actual_collection_at' => now()])->save();
            } elseif ($action === 'delivery_confirm') {
                $booking->forceFill(['fulfilment_status' => $next, 'actual_delivery_at' => now()])->save();
            } else {
                $booking->forceFill(['fulfilment_status' => $next])->save();
            }
            BookingFulfilmentEvent::query()->create(['public_id' => (string) Str::ulid(), 'booking_id' => $booking->getKey(), 'organisation_id' => $organisationId, 'allocation_id' => $allocation->id, 'actor_user_id' => $actorId, 'event_type' => $event, 'status' => 'recorded', 'occurred_at' => now(), 'recorded_at' => now(), 'recipient_name' => $data['recipient_name'] ?? null, 'confirmation_method' => $data['confirmation_method'] ?? null, 'notes' => $data['notes'] ?? null, 'details' => []]);
            BookingStatusHistory::query()->create(['booking_id' => $booking->getKey(), 'dimension' => 'fulfilment', 'from_status' => $required, 'to_status' => $next, 'actor_user_id' => $actorId, 'reason' => $action, 'metadata' => ['event_type' => $event], 'created_at' => now()]);
            $this->audit->handle($organisationId, $actorId, 'booking.fulfilment.'.$event, 'booking', $booking->public_id, ['fulfilment_status' => $required], ['fulfilment_status' => $next], $correlationId);
            $this->outbox->handle($booking, 'BookingMilestoneRecorded.v1', ['event_type' => $event]);

            return $booking->refresh()->load('stops');
        }, 3);
    }
}
