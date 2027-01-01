<?php

namespace App\Domains\Outbox;

use App\Mail\BookingUpdateMail;
use App\Mail\ComplianceExpiryReminderMail;
use App\Mail\CrmCustomerMessageMail;
use App\Mail\OrganisationInvitationMail;
use App\Mail\PublicContactEnquiryMail;
use App\Mail\QuotationUpdateMail;
use App\Mail\QuoteRequestAcknowledgementMail;
use App\Mail\QuoteRequestLeadMail;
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
            } elseif (in_array($event->event_type, ['inventory.analysis.completed.v1', 'inventory.confirmed.v1'], true)) {
                // Inventory state is already persisted for the customer and provider workspaces.
                // These informational events intentionally have no email or other external side effect.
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
            } elseif ($event->event_type === 'website.contact-enquiry.created.v1') {
                $enquiry = DB::table('public_contact_enquiries as enquiries')
                    ->join('organisations', 'organisations.id', '=', 'enquiries.organisation_id')
                    ->where('enquiries.organisation_id', $event->organisation_id)
                    ->where('enquiries.public_id', $payload['enquiry_id'] ?? '')
                    ->first(['enquiries.name', 'enquiries.email', 'enquiries.phone', 'enquiries.subject', 'enquiries.message',
                        'organisations.name as organisation_name', 'organisations.contact_email as organisation_notification_email', 'organisations.created_by']);
                if ($enquiry !== null) {
                    $administrators = DB::table('organisation_memberships as memberships')
                        ->join('access_roles as roles', 'roles.id', '=', 'memberships.role_id')
                        ->join('users', 'users.id', '=', 'memberships.user_id')
                        ->where('memberships.organisation_id', $event->organisation_id)
                        ->where('memberships.status', 'active')
                        ->whereIn('roles.key', ['organisation.owner', 'organisation.administrator'])
                        ->pluck('users.email')->filter()->unique()->values()->all();
                    $websiteRecipient = DB::table('organisation_website_settings')->where('organisation_id', $event->organisation_id)->value('contact_email');
                    $organisationRecipient = trim((string) $enquiry->organisation_notification_email);
                    $recipients = $organisationRecipient !== '' ? [$organisationRecipient]
                        : (is_string($websiteRecipient) && $websiteRecipient !== '' ? [$websiteRecipient] : $administrators);
                    if ($recipients === []) {
                        $fallback = $enquiry->contact_email ?: DB::table('users')->where('id', $enquiry->created_by)->value('email');
                        $recipients = is_string($fallback) && $fallback !== '' ? [$fallback] : [];
                    }
                    foreach ($recipients as $recipient) {
                        Mail::to($recipient)->send(new PublicContactEnquiryMail([
                            'name' => $enquiry->name, 'email' => $enquiry->email, 'phone' => $enquiry->phone,
                            'subject' => $enquiry->subject, 'message' => $enquiry->message,
                            'organisation' => $enquiry->organisation_name,
                        ]));
                    }
                }
            } elseif ($event->event_type === 'website.quote-request.created.v1') {
                $quote = DB::table('quote_requests as requests')
                    ->join('organisations', 'organisations.id', '=', 'requests.provider_organisation_id')
                    ->leftJoin('transport_services as transport', 'transport.id', '=', 'requests.transport_service_id')
                    ->where('requests.provider_organisation_id', $event->organisation_id)
                    ->where('requests.public_id', $payload['quote_request_id'] ?? '')
                    ->first(['requests.id as internal_id', 'requests.public_id', 'requests.contact_name', 'requests.contact_email', 'requests.contact_phone',
                        'requests.journey', 'requests.preferred_date', 'requests.preferred_time_window', 'requests.instructions',
                        'organisations.name as organisation_name', 'organisations.contact_email as organisation_notification_email',
                        'transport.name as service_name']);
                if ($quote !== null) {
                    $websiteRecipient = DB::table('organisation_website_settings')->where('organisation_id', $event->organisation_id)->value('contact_email');
                    $organisationRecipient = trim((string) $quote->organisation_notification_email);
                    $recipient = $organisationRecipient !== '' ? $organisationRecipient
                        : ((is_string($websiteRecipient) && $websiteRecipient !== '') ? $websiteRecipient
                            : DB::table('users')->where('id', DB::table('organisations')->where('id', $event->organisation_id)->value('created_by'))->value('email'));
                    if (is_string($recipient) && $recipient !== '') {
                        $journey = is_array($quote->journey) ? $quote->journey : json_decode((string) $quote->journey, true);
                        $collection = is_array($journey) ? ($journey['collection'] ?? []) : [];
                        $delivery = is_array($journey) ? ($journey['delivery'] ?? []) : [];
                        $items = DB::table('quote_request_items')->where('quote_request_id', $quote->internal_id)
                            ->orderBy('id')->get(['snapshot_name', 'quantity'])->map(static fn (object $item): array => [
                                'name' => (string) $item->snapshot_name, 'quantity' => (int) $item->quantity,
                            ])->all();
                        $crmUrl = rtrim((string) config('app.frontend_url'), '/').'/app/quotations?queue=review&request='.urlencode($quote->public_id);
                        Mail::to($recipient)->send(new QuoteRequestLeadMail([
                            'reference' => $quote->public_id,
                            'customer_name' => $quote->contact_name,
                            'customer_email' => $quote->contact_email,
                            'customer_phone' => $quote->contact_phone,
                            'service' => $quote->service_name ?: 'Not specified',
                            'collection' => trim(($collection['address_line_1'] ?? '').' '.($collection['postcode'] ?? '')),
                            'delivery' => trim(($delivery['address_line_1'] ?? '').' '.($delivery['postcode'] ?? '')),
                            'preferred_date' => $quote->preferred_date ?: 'Flexible',
                            'preferred_window' => $quote->preferred_time_window ?: 'Flexible',
                            'items' => $items,
                            'instructions' => $quote->instructions ?: null,
                            'organisation' => $quote->organisation_name,
                            'crm_url' => $crmUrl,
                            'preliminary_estimate' => is_array($payload['preliminary_estimate'] ?? null) ? $payload['preliminary_estimate'] : null,
                        ]));
                    }
                }
            } elseif ($event->event_type === 'website.quote-request.acknowledged.v1') {
                $quote = DB::table('quote_requests as requests')
                    ->join('organisations', 'organisations.id', '=', 'requests.provider_organisation_id')
                    ->where('requests.provider_organisation_id', $event->organisation_id)
                    ->where('requests.public_id', $payload['quote_request_id'] ?? '')
                    ->where('requests.guest_expires_at', '>', now())
                    ->first(['requests.public_id', 'requests.contact_name', 'requests.contact_email', 'requests.guest_credential_hash',
                        'organisations.name as organisation_name']);
                if ($quote !== null && is_string($payload['encrypted_credential'] ?? null)) {
                    $credential = Crypt::decryptString($payload['encrypted_credential']);
                    if (hash_equals((string) $quote->guest_credential_hash, hash('sha256', $credential))) {
                        $requestUrl = rtrim((string) config('app.frontend_url'), '/').'/quote/access#request_id='
                            .urlencode($quote->public_id).'&credential='.urlencode($credential);
                        Mail::to($quote->contact_email)->send(new QuoteRequestAcknowledgementMail(
                            $quote->organisation_name, $quote->contact_name, $quote->public_id, $requestUrl,
                        ));
                    }
                }
            } elseif ($event->event_type === 'crm.message.email-requested.v1') {
                if (config('mail.default') === 'log') {
                    DB::table('crm_messages')->where('organisation_id', $event->organisation_id)->where('public_id', $payload['message_id'] ?? '')->update(['delivery_status' => 'not_configured', 'updated_at' => now()]);
                } else {
                    $message = DB::table('crm_messages as messages')
                        ->join('crm_conversations as conversations', function ($join): void {
                            $join->on('conversations.id', '=', 'messages.conversation_id')->on('conversations.organisation_id', '=', 'messages.organisation_id');
                        })
                        ->join('organisations', 'organisations.id', '=', 'messages.organisation_id')
                        ->where('messages.organisation_id', $event->organisation_id)
                        ->where('messages.public_id', $payload['message_id'] ?? '')
                        ->where('messages.kind', 'email')->whereIn('messages.delivery_status', ['queued', 'failed'])
                        ->first(['messages.id', 'messages.body', 'messages.subject', 'conversations.customer_email', 'organisations.name as organisation_name']);
                    if ($message !== null) {
                        Mail::to($message->customer_email)->send(new CrmCustomerMessageMail($message->organisation_name, $message->subject, $message->body));
                        DB::table('crm_messages')->where('organisation_id', $event->organisation_id)->where('id', $message->id)->update(['delivery_status' => 'sent', 'sent_at' => now(), 'updated_at' => now()]);
                    }
                }
            } elseif (str_starts_with($event->event_type, 'Quotation')) {
                $quotation = Quotation::query()->where('public_id', $payload['quotation_id'] ?? '')
                    ->with(['provider', 'quoteRequest'])->first();
                if ($quotation !== null) {
                    $organisation = DB::table('organisations')->where('id', $event->organisation_id)->first(['name', 'contact_email', 'contact_phone']);
                    $website = DB::table('organisation_website_settings')->where('organisation_id', $event->organisation_id)->first(['brand_name', 'contact_email', 'contact_phone']);
                    $brand = is_string($website?->brand_name) && $website->brand_name !== '' ? $website->brand_name : ($organisation->name ?? 'Your transport provider');
                    $contactEmail = $website?->contact_email ?: ($organisation->contact_email ?? null);
                    $notificationEmail = $organisation->contact_email ?: $website?->contact_email;
                    $contactPhone = $website?->contact_phone ?: ($organisation->contact_phone ?? null);
                    $recipient = $event->event_type === 'QuotationAccepted.v1'
                        ? ($notificationEmail ?: DB::table('users')->where('id', $quotation->provider->created_by)->value('email'))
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
                    $notificationEmail = $organisation->contact_email ?: $website?->contact_email;
                    $contactPhone = $website?->contact_phone ?: ($organisation->contact_phone ?? null);
                    $recipients = array_filter([$snapshot['customer']['email'] ?? null, $notificationEmail]);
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
                    'website.contact-enquiry.created.v1' => ['enquiry_id' => $payload['enquiry_id']],
                    'website.quote-request.created.v1' => ['quote_request_id' => $payload['quote_request_id']],
                    'website.quote-request.acknowledged.v1' => ['quote_request_id' => $payload['quote_request_id']],
                    'inventory.analysis.completed.v1' => ['analysis_id' => $payload['analysis_id'], 'status' => $payload['status'], 'suggestion_count' => $payload['suggestion_count']],
                    'inventory.confirmed.v1' => ['quote_request_id' => $payload['quote_request_id'], 'inventory_confirmed' => true,
                        'item_count' => $payload['item_count'], 'actor_type' => $payload['actor_type']],
                    'crm.message.email-requested.v1' => ['message_id' => $payload['message_id']],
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
            if ($event->event_type === 'crm.message.email-requested.v1' && $attempt >= $maxAttempts) {
                DB::table('crm_messages')->where('organisation_id', $event->organisation_id)->where('public_id', data_get($payload ?? [], 'message_id'))->update(['delivery_status' => 'failed', 'updated_at' => now()]);
            }
            DB::table('outbox_events')->where('id', $eventId)->where('attempts', $attempt)->update([
                'status' => $attempt >= $maxAttempts ? 'failed' : 'pending',
                'available_at' => now()->addMinutes($delayMinutes), 'locked_at' => null,
                'last_error' => class_basename($exception), 'updated_at' => now(),
            ]);
        }
    }
}
