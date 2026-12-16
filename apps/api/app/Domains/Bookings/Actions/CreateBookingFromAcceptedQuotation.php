<?php

namespace App\Domains\Bookings\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Enums\OrganisationStatus;
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use App\Models\Quotation;
use App\Models\QuotationAcceptance;
use App\Models\QuotationRevision;
use App\Models\QuoteRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CreateBookingFromAcceptedQuotation
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /** @param array<string,array{name?:string,telephone?:string|null,email?:string|null,instructions?:string|null}> $contacts */
    public function handle(Quotation $quotation, ?int $customerUserId, bool $verifiedGuest, ?string $correlationId = null, array $contacts = []): Booking
    {
        return DB::transaction(function () use ($quotation, $customerUserId, $verifiedGuest, $correlationId, $contacts): Booking {
            $quote = Quotation::query()->whereKey($quotation->getKey())->lockForUpdate()->firstOrFail();
            $request = QuoteRequest::query()->whereKey($quote->quote_request_id)->where('provider_organisation_id', $quote->provider_organisation_id)->lockForUpdate()->firstOrFail();
            if ($customerUserId !== null && (int) $request->customer_user_id !== $customerUserId) {
                throw ValidationException::withMessages(['customer' => 'The customer does not own this quotation.']);
            }
            if ($customerUserId === null && (! $verifiedGuest || $request->contact_verified_at === null)) {
                throw ValidationException::withMessages(['customer' => 'Verified guest access is required to create the booking.']);
            }
            $acceptance = QuotationAcceptance::query()->where('quotation_id', $quote->getKey())->lockForUpdate()->first();
            if ($acceptance === null) {
                throw ValidationException::withMessages(['quotation' => 'Only an accepted quotation can become a booking.']);
            }
            $existing = Booking::query()->where('quotation_acceptance_id', $acceptance->getKey())->first();
            if ($existing !== null) {
                return $existing->load(['contacts', 'stops']);
            }
            if ($quote->status !== 'accepted' || ($acceptance->customer_user_id !== null && (int) $acceptance->customer_user_id !== (int) $customerUserId) || ($customerUserId === null && $acceptance->customer_user_id !== null)) {
                throw ValidationException::withMessages(['quotation' => 'The accepted agreement is not available to this customer.']);
            }
            $provider = $quote->provider()->firstOrFail();
            if ($provider->status !== OrganisationStatus::Active) {
                throw ValidationException::withMessages(['provider' => 'The provider is not active.']);
            }
            $revision = QuotationRevision::query()->whereKey($acceptance->quotation_revision_id)->where('quotation_id', $quote->getKey())->where('status', 'issued')->firstOrFail();
            $service = $request->transportService()->first();
            if ($service === null) {
                throw ValidationException::withMessages(['service' => 'The accepted request has no identifiable transport service.']);
            }
            $snapshot = [
                'schema_version' => 1,
                'quotation' => ['quotation_id' => $quote->public_id, 'revision_id' => $revision->getKey(), 'revision_number' => $revision->revision_number, 'acceptance_id' => $acceptance->getKey(), 'accepted_at' => $acceptance->accepted_at->toISOString()],
                'provider' => ['organisation_id' => $provider->public_id, 'name' => $provider->name, 'timezone' => $provider->timezone],
                'customer' => ['user_id' => $request->customer_user_id, 'name' => $request->contact_name, 'email' => $request->contact_email, 'telephone' => $request->contact_phone],
                'service' => ['service_id' => $service->public_id, 'code' => $service->code, 'name' => $service->name],
                'channel' => $request->channel, 'journey' => $request->journey,
                'inventory' => $request->items()->orderBy('id')->get()->map(fn ($item): array => $item->toArray())->all(),
                'collection_access' => $request->collection_access, 'delivery_access' => $request->delivery_access,
                'quotation_snapshot' => $revision->snapshot,
                'line_items' => $revision->lineItems()->get()->map(fn ($item): array => $item->toArray())->all(),
                'rate_card_version_id' => $revision->rate_card_version_id, 'terms_version' => $acceptance->terms_version,
                'terms' => $revision->customer_terms, 'requested_date' => $request->preferred_date?->toDateString(),
                'requested_time_window' => $request->preferred_time_window,
            ];
            DB::table('booking_number_sequences')->insertOrIgnore(['provider_organisation_id' => $provider->getKey(), 'next_number' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $sequence = DB::table('booking_number_sequences')->where('provider_organisation_id', $provider->getKey())->lockForUpdate()->first();
            $number = (int) $sequence->next_number;
            DB::table('booking_number_sequences')->where('provider_organisation_id', $provider->getKey())->update(['next_number' => $number + 1, 'updated_at' => now()]);
            [$requestedStart, $requestedEnd] = $this->requestedWindow($request, $provider->timezone);
            $booking = Booking::query()->create([
                'provider_organisation_id' => $provider->getKey(), 'quote_request_id' => $request->getKey(), 'quotation_acceptance_id' => $acceptance->getKey(),
                'customer_user_id' => $acceptance->customer_user_id, 'booking_reference' => 'VN-B-'.str_pad((string) $number, 7, '0', STR_PAD_LEFT),
                'status' => 'awaiting_confirmation', 'currency' => $acceptance->currency, 'total_minor' => $acceptance->accepted_amount_minor, 'current_total_minor' => $acceptance->accepted_amount_minor, 'snapshot' => $snapshot,
                'requested_start_at' => $requestedStart, 'requested_end_at' => $requestedEnd,
            ]);
            foreach ([['collection', 1], ['delivery', 2]] as [$role, $position]) {
                $location = $request->journey[$role] ?? [];
                $contact = $contacts[$role] ?? [];
                $booking->stops()->create(['position' => $position, 'type' => $role, 'location_snapshot' => $location, 'instructions' => $request->instructions]);
                $booking->contacts()->create(['role' => $role, 'name' => $contact['name'] ?? $request->contact_name, 'telephone' => $contact['telephone'] ?? $request->contact_phone, 'email' => $contact['email'] ?? $request->contact_email, 'instructions' => $contact['instructions'] ?? $request->instructions, 'address_snapshot' => $location]);
            }
            BookingStatusHistory::query()->create(['booking_id' => $booking->getKey(), 'dimension' => 'booking', 'to_status' => 'awaiting_confirmation', 'actor_user_id' => $customerUserId, 'reason' => 'Quotation accepted', 'metadata' => ['acceptance_id' => $acceptance->getKey()], 'created_at' => now()]);
            $this->audit->handle($provider->getKey(), $customerUserId, 'booking.created', 'booking', $booking->public_id, null, ['reference' => $booking->booking_reference, 'amount_minor' => $booking->total_minor, 'currency' => $booking->currency], $correlationId);
            DB::table('outbox_events')->insert(['id' => (string) Str::ulid(), 'event_type' => 'BookingCreated.v1', 'aggregate_type' => 'booking', 'aggregate_id' => $booking->public_id, 'organisation_id' => $provider->getKey(), 'payload_version' => 1, 'payload' => json_encode(['booking_id' => $booking->public_id, 'booking_reference' => $booking->booking_reference, 'quotation_id' => $quote->public_id], JSON_THROW_ON_ERROR), 'status' => 'pending', 'available_at' => now(), 'attempts' => 0, 'created_at' => now(), 'updated_at' => now()]);

            return $booking->load(['contacts', 'stops']);
        }, 3);
    }

    /** @return array{CarbonImmutable|null,CarbonImmutable|null} */
    private function requestedWindow(QuoteRequest $request, string $timezone): array
    {
        if ($request->preferred_date === null) {
            return [null, null];
        }
        $date = $request->preferred_date->toDateString();
        if (preg_match('/^(\d{2}:\d{2})\s*[–-]\s*(\d{2}:\d{2})$/u', trim((string) $request->preferred_time_window), $matches) === 1) {
            $start = CarbonImmutable::parse($date.' '.$matches[1], $timezone)->utc();
            $end = CarbonImmutable::parse($date.' '.$matches[2], $timezone)->utc();
            if ($end->lessThanOrEqualTo($start)) {
                $end = $end->addDay();
            }

            return [$start, $end];
        }

        return [CarbonImmutable::parse($date, $timezone)->startOfDay()->utc(), CarbonImmutable::parse($date, $timezone)->endOfDay()->utc()];
    }
}
