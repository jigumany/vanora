<?php

namespace App\Domains\Bookings\Amendments\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Bookings\RecordBookingOutboxEvent;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ApplyOperationalAmendment
{
    public function __construct(private readonly RecordAuditEvent $audit, private readonly RecordBookingOutboxEvent $outbox) {}

    /** @param array<string,mixed> $data */
    public function handle(string $bookingPublicId, ?int $actorId, array $data, ?int $expectedOrganisationId = null, ?string $correlationId = null): array
    {
        return DB::transaction(function () use ($bookingPublicId, $actorId, $data, $expectedOrganisationId, $correlationId): array {
            $booking = Booking::query()->where('public_id', $bookingPublicId)->when($expectedOrganisationId !== null, fn ($query) => $query->where('provider_organisation_id', $expectedOrganisationId))->lockForUpdate()->firstOrFail();
            if (in_array($booking->status, ['cancelled', 'completed', 'failed'], true)) {
                throw ValidationException::withMessages(['booking' => 'This booking cannot be amended.']);
            }
            $before = [];
            $after = [];
            foreach (($data['contacts'] ?? []) as $role => $fields) {
                $contact = $booking->contacts()->where('role', $role)->lockForUpdate()->firstOrFail();
                $before['contacts'][$role] = $contact->only(['name', 'telephone', 'email', 'instructions']);
                $contact->fill($fields)->save();
                $after['contacts'][$role] = $contact->fresh()->only(['name', 'telephone', 'email', 'instructions']);
            }
            foreach (($data['stop_instructions'] ?? []) as $type => $instructions) {
                $stop = $booking->stops()->where('type', $type)->lockForUpdate()->firstOrFail();
                $before['stop_instructions'][$type] = $stop->instructions;
                $stop->forceFill(['instructions' => $instructions])->save();
                $after['stop_instructions'][$type] = $instructions;
            }
            if ($after === []) {
                throw ValidationException::withMessages(['amendment' => 'Provide at least one contact or instruction change.']);
            }
            DB::table('booking_operational_amendments')->insert(['organisation_id' => $booking->provider_organisation_id, 'booking_id' => $booking->getKey(), 'actor_user_id' => $actorId, 'field_group' => 'operational', 'reason' => $data['reason'], 'before_snapshot' => json_encode($before, JSON_THROW_ON_ERROR), 'after_snapshot' => json_encode($after, JSON_THROW_ON_ERROR), 'created_at' => now()]);
            $this->audit->handle($booking->provider_organisation_id, $actorId, 'booking.operational_amended', 'booking', $booking->public_id, $before, ['after' => $after, 'reason' => $data['reason']], $correlationId);
            $this->outbox->handle($booking, 'BookingOperationalAmended.v1');

            return ['booking_id' => $booking->public_id, 'changes' => $after];
        }, 3);
    }
}
