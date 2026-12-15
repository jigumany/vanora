<?php

namespace App\Domains\Quotations;

use App\Models\QuoteRequest;

final class QuoteRequestFingerprint
{
    public function make(QuoteRequest $request): string
    {
        $request->loadMissing('items');
        $items = $request->items->sortBy('public_id')->map(static fn ($item): array => [
            'id' => $item->public_id, 'updated_at' => $item->updated_at?->format('Y-m-d\TH:i:s.uP'),
            'snapshot_name' => $item->snapshot_name, 'snapshot_code' => $item->snapshot_code,
            'snapshot' => $item->snapshot, 'quantity' => $item->quantity,
            'length_mm' => $item->length_mm, 'width_mm' => $item->width_mm, 'height_mm' => $item->height_mm,
            'weight_grams' => $item->weight_grams, 'weight_known' => $item->weight_known,
            'measurement_source' => $item->measurement_source, 'stackable' => $item->stackable,
            'fragile' => $item->fragile, 'requires_disassembly' => $item->requires_disassembly,
            'handling_requirements' => $item->handling_requirements, 'manual_review_required' => $item->manual_review_required,
        ])->values()->all();
        $payload = [
            'public_id' => $request->public_id, 'updated_at' => $request->updated_at?->format('Y-m-d\TH:i:s.uP'),
            'contact_name' => $request->contact_name, 'contact_email' => $request->contact_email,
            'contact_phone' => $request->contact_phone, 'channel' => $request->channel,
            'transport_service_id' => $request->transport_service_id, 'instructions' => $request->instructions,
            'inventory_confirmed' => $request->inventory_confirmed,
            'journey' => $request->journey, 'collection_access' => $request->collection_access,
            'delivery_access' => $request->delivery_access, 'preferred_date' => $request->preferred_date?->toDateString(),
            'preferred_time_window' => $request->preferred_time_window, 'items' => $items,
        ];

        return hash('sha256', json_encode($this->canonicalize($payload), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private function canonicalize(array $value): array
    {
        foreach ($value as $key => $nested) {
            if (is_array($nested)) {
                $value[$key] = $this->canonicalize($nested);
            }
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
