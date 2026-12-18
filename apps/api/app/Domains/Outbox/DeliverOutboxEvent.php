<?php

namespace App\Domains\Outbox;

use App\Mail\BookingUpdateMail;
use App\Mail\ComplianceExpiryReminderMail;
use App\Mail\OrganisationInvitationMail;
use App\Mail\QuotationUpdateMail;
use App\Models\Quotation;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class DeliverOutboxEvent
{
    public function handle(string $eventId, int $attempt): void
    {
        $event = DB::table('outbox_events')->where('id', $eventId)->where('status', 'processing')->where('attempts', $attempt)->first();
        if (! $event) {
            return;
        }

        try {
            $payload = json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR);
            if ($event->event_type === 'organisation.created.v1') {
                // Creation currently has no external side effect; consuming the versioned event clears it safely.
            } elseif ($event->event_type === 'organisation.invitation.created.v1') {
                $invitation = DB::table('organisation_invitations as invitations')
                    ->join('organisations', 'organisations.id', '=', 'invitations.organisation_id')
                    ->where('invitations.organisation_id', $event->organisation_id)
                    ->where('invitations.public_id', $payload['invitation_id'])->first([
                        'invitations.email', 'invitations.token_hash', 'invitations.expires_at',
                        'invitations.accepted_at', 'invitations.revoked_at', 'organisations.name',
                    ]);
                if ($invitation && ! $invitation->accepted_at && ! $invitation->revoked_at && $invitation->expires_at > now()) {
                    $token = Crypt::decryptString($payload['encrypted_token']);
                    if (hash_equals($invitation->token_hash, hash('sha256', $token))) {
                        $url = rtrim((string) config('app.frontend_url'), '/').'/invitations/accept#invitation_id='.urlencode($payload['invitation_id']).'&token='.urlencode($token);
                        Mail::to($invitation->email)->send(new OrganisationInvitationMail($invitation->name, $url, config('vanora.invitation_expires_hours', 72)));
                    }
                }
            } elseif ($event->event_type === 'compliance.document.expiry-reminder.v1') {
                $organisation = DB::table('organisations')->join('users', 'users.id', '=', 'organisations.created_by')
                    ->where('organisations.id', $event->organisation_id)->first(['organisations.name', 'organisations.contact_email', 'users.email as owner_email']);
                if ($organisation) {
                    Mail::to($organisation->contact_email ?: $organisation->owner_email)->send(new ComplianceExpiryReminderMail($organisation->name, $payload['expires_on'], $payload['reminder_type']));
                }
            } elseif (str_starts_with($event->event_type, 'Quotation')) {
                $quotation = Quotation::query()->where('public_id', $payload['quotation_id'] ?? '')
                    ->with(['provider', 'quoteRequest'])->first();
                if ($quotation !== null) {
                    $organisation = DB::table('organisations')->where('id', $event->organisation_id)->first(['name', 'contact_email', 'contact_phone']);
                    $website = DB::table('organisation_website_settings')->where('organisation_id', $event->organisation_id)->first(['brand_name', 'contact_email', 'contact_phone']);
                    $brand = is_string($website?->brand_name) && $website->brand_name !== '' ? $website->brand_name : ($organisation->name ?? 'Your transport provider');
                    $contactEmail = $website?->contact_email ?: ($organisation->contact_email ?? null);
                    $contactPhone = $website?->contact_phone ?: ($organisation->contact_phone ?? null);
                    $recipient = $event->event_type === 'QuotationAccepted.v1'
                        ? ($contactEmail ?: DB::table('users')->where('id', $quotation->provider->created_by)->value('email'))
                        : $quotation->quoteRequest->contact_email;
                    if (is_string($recipient) && $recipient !== '') {
                        Mail::to($recipient)->send(new QuotationUpdateMail($brand, $quotation->quote_number, $event->event_type, $payload, $contactEmail, $contactPhone));
                    }
                }
            } elseif (str_starts_with($event->event_type, 'Booking')) {
                $booking = DB::table('bookings')->where('public_id', $payload['booking_id'] ?? '')->where('provider_organisation_id', $event->organisation_id)->first();
                if ($booking !== null) {
                    $snapshot = json_decode($booking->snapshot, true, flags: JSON_THROW_ON_ERROR);
                    $organisation = DB::table('organisations')->where('id', $event->organisation_id)->first(['name', 'contact_email', 'contact_phone']);
                    $website = DB::table('organisation_website_settings')->where('organisation_id', $event->organisation_id)->first(['brand_name', 'contact_email', 'contact_phone']);
                    $brand = is_string($website?->brand_name) && $website->brand_name !== '' ? $website->brand_name : ($organisation->name ?? 'Vanora');
                    $contactEmail = $website?->contact_email ?: ($organisation->contact_email ?? null);
                    $contactPhone = $website?->contact_phone ?: ($organisation->contact_phone ?? null);
                    $recipients = array_filter([$snapshot['customer']['email'] ?? null, $contactEmail]);
                    $driver = DB::table('booking_allocations as a')->join('workforce_profiles as w', 'w.id', '=', 'a.driver_workforce_id')->join('organisation_memberships as m', 'm.id', '=', 'w.membership_id')->join('users as u', 'u.id', '=', 'm.user_id')->where('a.booking_id', $booking->id)->where('a.status', 'allocated')->value('u.email');
                    if (is_string($driver) && $driver !== '') {
                        $recipients[] = $driver;
                    }
                    foreach (array_unique($recipients) as $recipient) {
                        if (is_string($recipient) && $recipient !== '') {
                            Mail::to($recipient)->send(new BookingUpdateMail($booking->booking_reference, $payload, $brand, $contactEmail, $contactPhone));
                        }
                    }
                }
            } else {
                throw new \UnexpectedValueException('Unsupported outbox event type.');
            }

            $completedPayload = str_starts_with($event->event_type, 'Booking') ? ['booking_id' => $payload['booking_id'] ?? null]
                : (str_starts_with($event->event_type, 'Quotation') ? ['quotation_id' => $payload['quotation_id'] ?? null, 'revision' => $payload['revision'] ?? null] : match ($event->event_type) {
                    'organisation.invitation.created.v1' => ['invitation_id' => $payload['invitation_id']],
                    'compliance.document.expiry-reminder.v1' => ['document_id' => $payload['document_id'], 'reminder_type' => $payload['reminder_type']],
                    default => ['organisation_id' => $payload['organisation_id']],
                });

            DB::table('outbox_events')->where('id', $eventId)->where('attempts', $attempt)->update([
                'status' => 'processed', 'processed_at' => now(), 'locked_at' => null,
                'payload' => json_encode($completedPayload, JSON_THROW_ON_ERROR),
                'last_error' => null, 'updated_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            $maxAttempts = config('vanora.outbox_max_attempts', 8);
            $delayMinutes = min(60, 2 ** min($attempt, 6));
            DB::table('outbox_events')->where('id', $eventId)->where('attempts', $attempt)->update([
                'status' => $attempt >= $maxAttempts ? 'failed' : 'pending',
                'available_at' => now()->addMinutes($delayMinutes), 'locked_at' => null,
                'last_error' => class_basename($exception), 'updated_at' => now(),
            ]);
        }
    }
}
