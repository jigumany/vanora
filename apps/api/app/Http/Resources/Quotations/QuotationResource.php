<?php

namespace App\Http\Resources\Quotations;

use App\Models\Quotation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Quotation */
class QuotationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'quote_number' => $this->quote_number,
            'status' => $this->status,
            'latest_revision' => $this->latest_revision,
            'request' => $this->whenLoaded('quoteRequest', fn () => [
                'id' => $this->quoteRequest->public_id,
                'contact_name' => $this->quoteRequest->contact_name,
                'contact_email' => $this->quoteRequest->contact_email,
                'contact_phone' => $this->quoteRequest->contact_phone,
                'channel' => $this->quoteRequest->channel,
                'journey' => $this->quoteRequest->journey,
                'analysis_status' => $this->quoteRequest->getAttribute('analysis_status'),
                'collection_access' => $this->quoteRequest->collection_access,
                'delivery_access' => $this->quoteRequest->delivery_access,
                'inventory_confirmed' => $this->quoteRequest->inventory_confirmed,
                'items' => $this->quoteRequest->items->map(static fn ($item): array => [
                    'id' => $item->public_id ?? null,
                    'name' => $item->snapshot_name,
                    'quantity' => $item->quantity,
                    'length_mm' => $item->length_mm,
                    'width_mm' => $item->width_mm,
                    'height_mm' => $item->height_mm,
                    'weight_grams' => $item->weight_grams,
                    'source' => $item->source,
                    'fragile' => $item->fragile,
                    'handling_requirements' => $item->handling_requirements,
                ]),
            ]),
            'revisions' => $this->whenLoaded('revisions', fn () => $this->revisions->map(static fn ($revision): array => [
                'revision' => $revision->revision_number,
                'type' => $revision->type,
                'status' => $revision->status,
                'currency' => $revision->currency,
                'subtotal_minor' => $revision->subtotal_minor,
                'discount_minor' => $revision->discount_minor,
                'tax_minor' => $revision->tax_minor,
                'total_minor' => $revision->total_minor,
                'valid_until' => $revision->valid_until,
                'issued_at' => $revision->issued_at,
                'terms_version' => $revision->terms_version,
                'snapshot' => $revision->snapshot,
                'line_items' => $revision->lineItems->map(static fn ($line): array => [
                    'code' => $line->code, 'description' => $line->description, 'quantity' => $line->quantity,
                    'unit' => $line->unit, 'unit_rate_minor' => $line->unit_rate_minor, 'net_minor' => $line->net_minor,
                    'discount_minor' => $line->discount_minor, 'tax_minor' => $line->tax_minor, 'total_minor' => $line->total_minor,
                ]),
            ])),
            'created_at' => $this->created_at,
        ];
    }
}
