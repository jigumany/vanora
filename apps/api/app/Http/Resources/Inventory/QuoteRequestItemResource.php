<?php

namespace App\Http\Resources\Inventory;

use App\Models\QuoteRequestItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin QuoteRequestItem */
final class QuoteRequestItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'public_id' => $this->public_id,
            'name' => $this->snapshot_name,
            'code' => $this->snapshot_code,
            'source' => $this->source,
            'snapshot' => $this->snapshot,
            'quantity' => $this->quantity,
            'length_mm' => $this->length_mm,
            'width_mm' => $this->width_mm,
            'height_mm' => $this->height_mm,
            'weight_grams' => $this->weight_grams,
            'weight_known' => $this->weight_known,
            'measurement_source' => $this->measurement_source,
            'stackable' => $this->stackable,
            'fragile' => $this->fragile,
            'requires_disassembly' => $this->requires_disassembly,
            'handling_requirements' => $this->handling_requirements,
            'manual_review_required' => $this->manual_review_required,
        ];
    }
}
