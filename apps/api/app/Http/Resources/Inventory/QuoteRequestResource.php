<?php

namespace App\Http\Resources\Inventory;

use App\Models\QuoteRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin QuoteRequest */
final class QuoteRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'public_id' => $this->public_id,
            'channel' => $this->channel,
            'status' => $this->status,
            'contact_name' => $this->contact_name,
            'contact_email' => $this->contact_email,
            'contact_phone' => $this->contact_phone,
            'transport_service_id' => $this->transportService?->public_id,
            'journey' => $this->journey,
            'preferred_date' => $this->preferred_date?->toDateString(),
            'preferred_time_window' => $this->preferred_time_window,
            'instructions' => $this->instructions,
            'collection_access' => $this->collection_access,
            'delivery_access' => $this->delivery_access,
            'inventory_confirmed' => $this->inventory_confirmed,
            'contact_verified' => $this->contact_verified_at !== null,
            'items' => $this->items->map(static fn ($item): array => [
                'id' => $item->public_id, 'name' => $item->snapshot_name, 'code' => $item->snapshot_code,
                'source' => $item->source, 'snapshot' => $item->snapshot, 'quantity' => $item->quantity,
                'length_mm' => $item->length_mm, 'width_mm' => $item->width_mm, 'height_mm' => $item->height_mm,
                'weight_grams' => $item->weight_grams, 'weight_known' => $item->weight_known,
                'measurement_source' => $item->measurement_source, 'stackable' => $item->stackable,
                'fragile' => $item->fragile, 'requires_disassembly' => $item->requires_disassembly,
                'handling_requirements' => $item->handling_requirements, 'manual_review_required' => $item->manual_review_required,
            ])->all(),
            'created_at' => $this->created_at,
            'inventory_total_count' => $this->resource->relationLoaded('items') ? $this->items->sum('quantity') : null,
        ];
    }
}
