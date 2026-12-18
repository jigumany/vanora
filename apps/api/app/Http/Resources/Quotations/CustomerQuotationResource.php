<?php

namespace App\Http\Resources\Quotations;

use App\Models\Quotation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Quotation */
class CustomerQuotationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $revision = $this->resource->relationLoaded('revisions') ? $this->revisions->firstWhere('revision_number', $this->latest_revision) : null;
        $snapshot = $revision->snapshot ?? [];
        $pricing = $snapshot['pricing'] ?? [];
        $reviewReasons = $revision?->status === 'issued' || $revision?->status === 'expired' || $revision?->status === 'withdrawn'
            || $revision?->status === 'superseded'
            ? ($snapshot['manual_review_reasons'] ?? [])
            : ($pricing['manual_review_reasons'] ?? $snapshot['manual_review_reasons'] ?? []);
        $lines = $revision?->relationLoaded('lineItems') ? $revision->lineItems : collect();

        return [
            'id' => $this->public_id,
            'provider' => $this->resource->relationLoaded('provider') ? [
                'name' => $this->provider->name,
                'contact_email' => $this->provider->contact_email,
                'contact_phone' => $this->provider->contact_phone,
            ] : null,
            'reference' => $this->quote_number,
            'status' => $this->status,
            'revision' => $revision?->revision_number,
            'type' => $revision?->type,
            'currency' => $revision?->currency,
            'subtotal_minor' => $revision?->subtotal_minor,
            'discount_minor' => $revision?->discount_minor,
            'tax_minor' => $revision?->tax_minor,
            'total_minor' => $revision?->total_minor,
            'valid_until' => $revision?->valid_until,
            'issued_at' => $revision?->issued_at,
            'terms' => $revision?->customer_terms,
            'terms_version' => $revision?->terms_version,
            'assumptions' => $pricing['assumptions'] ?? [],
            'manual_review_reasons' => $reviewReasons,
            'journey' => $snapshot['quote_request']['journey'] ?? null,
            'preferred_date' => $snapshot['quote_request']['preferred_date'] ?? null,
            'inventory' => array_map(static function (array $item): array {
                $itemSnapshot = is_array($item['snapshot'] ?? null) ? $item['snapshot'] : [];
                unset($itemSnapshot['required_equipment']);

                return [
                    'name' => $item['snapshot_name'] ?? 'Item', 'quantity' => $item['quantity'] ?? 1,
                    'dimensions_mm' => [$item['length_mm'] ?? null, $item['width_mm'] ?? null, $item['height_mm'] ?? null],
                    'weight_grams' => $item['weight_grams'] ?? null, 'measurement_source' => $item['measurement_source'] ?? null,
                    'snapshot' => $itemSnapshot,
                ];
            }, is_array($snapshot['inventory'] ?? null) ? $snapshot['inventory'] : []),
            'route' => $snapshot['route']['customer_summary'] ?? null,
            'capacity' => $snapshot['capacity']['customer_summary'] ?? null,
            'labour' => is_array($snapshot['labour'] ?? null) ? array_intersect_key($snapshot['labour'], array_flip([
                'recommended_crew_size', 'driver_included', 'additional_loading_assistants', 'customer_assistance_acknowledged',
                'manual_assessment_required', 'reasons',
            ])) : null,
            'line_items' => $lines->map(static fn ($line): array => [
                'code' => $line->code, 'description' => $line->description, 'quantity' => $line->quantity,
                'unit' => $line->unit, 'unit_rate_minor' => $line->unit_rate_minor,
                'net_minor' => $line->net_minor, 'discount_minor' => $line->discount_minor,
                'tax_minor' => $line->tax_minor, 'total_minor' => $line->total_minor,
            ]),
            'can_accept' => $this->status === 'issued' && in_array($revision?->type, ['fixed', 'manual'], true)
                && $revision->status === 'issued' && $revision->valid_until !== null && $revision->valid_until->isFuture()
                && ($snapshot['inventory_confirmed'] ?? false) === true
                && $reviewReasons === [],
        ];
    }
}
