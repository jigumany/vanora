<?php

namespace App\Domains\Quotations\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Models\Organisation;
use App\Models\Quotation;
use App\Models\QuotationRevision;
use App\Models\QuoteRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateQuotationDraft
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    public function handle(QuoteRequest $request, User $actor, ?string $correlationId = null): Quotation
    {
        return DB::transaction(function () use ($request, $actor, $correlationId): Quotation {
            $lockedRequest = QuoteRequest::query()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();
            if (! $lockedRequest->contact_verified_at && ! $lockedRequest->customer_user_id) {
                throw ValidationException::withMessages(['quote_request' => 'The customer must verify their contact before a quotation can be created.']);
            }
            $provider = Organisation::query()->findOrFail($lockedRequest->provider_organisation_id);
            DB::table('quotation_number_sequences')->insertOrIgnore([
                'provider_organisation_id' => $provider->getKey(), 'next_number' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $sequence = DB::table('quotation_number_sequences')->where('provider_organisation_id', $provider->getKey())->lockForUpdate()->firstOrFail();
            $number = (int) $sequence->next_number;
            DB::table('quotation_number_sequences')->where('provider_organisation_id', $provider->getKey())->update(['next_number' => $number + 1, 'updated_at' => now()]);

            $quotation = Quotation::query()->create([
                'provider_organisation_id' => $provider->getKey(), 'quote_request_id' => $lockedRequest->getKey(),
                'quote_number' => 'VN-Q-'.str_pad((string) $number, 7, '0', STR_PAD_LEFT),
                'latest_revision' => 1, 'status' => 'draft', 'created_by' => $actor->getKey(),
            ]);
            $lockedRequest->loadMissing('items');
            $snapshot = [
                'schema_version' => 1,
                'quote_request' => [
                    'public_id' => $lockedRequest->public_id, 'contact_name' => $lockedRequest->contact_name,
                    'contact_email' => $lockedRequest->contact_email, 'contact_phone' => $lockedRequest->contact_phone,
                    'channel' => $lockedRequest->channel, 'transport_service_id' => $lockedRequest->transport_service_id,
                    'journey' => $lockedRequest->journey, 'preferred_date' => $lockedRequest->preferred_date?->toDateString(),
                    'preferred_time_window' => $lockedRequest->preferred_time_window, 'instructions' => $lockedRequest->instructions,
                ],
                'inventory' => $lockedRequest->items->map(static fn ($item): array => [
                    'snapshot_code' => $item->snapshot_code, 'snapshot_name' => $item->snapshot_name, 'snapshot' => $item->snapshot,
                    'quantity' => $item->quantity, 'length_mm' => $item->length_mm, 'width_mm' => $item->width_mm,
                    'height_mm' => $item->height_mm, 'weight_grams' => $item->weight_grams, 'source' => $item->source,
                    'measurement_source' => $item->measurement_source, 'stackable' => $item->stackable,
                    'fragile' => $item->fragile, 'requires_disassembly' => $item->requires_disassembly,
                    'manual_review_required' => $item->manual_review_required, 'handling_requirements' => $item->handling_requirements,
                ])->all(),
                'access' => ['collection' => $lockedRequest->collection_access, 'delivery' => $lockedRequest->delivery_access],
                'inventory_confirmed' => $lockedRequest->inventory_confirmed,
                'provider' => ['public_id' => $provider->public_id, 'name' => $provider->name, 'currency' => $provider->currency],
            ];
            QuotationRevision::query()->create([
                'quotation_id' => $quotation->getKey(), 'revision_number' => 1, 'type' => 'estimated', 'status' => 'draft',
                'currency' => $provider->currency, 'snapshot' => $snapshot, 'terms_version' => 'vanora-quote-1',
                'customer_terms' => 'This estimate is not a booking or a vehicle reservation. Transport fulfilment requires a separate booking confirmation.',
                'created_by' => $actor->getKey(),
            ]);
            $this->audit->handle($provider->getKey(), $actor->getKey(), 'quotation.draft.created', 'quotation', $quotation->public_id, null, ['quote_number' => $quotation->quote_number, 'revision' => 1], $correlationId);

            return $quotation->load('revisions.lineItems');
        });
    }
}
