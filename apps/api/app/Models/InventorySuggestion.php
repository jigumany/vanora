<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $public_id
 * @property int|null $inventory_item_id
 * @property array<int, string> $candidate_item_public_ids
 * @property array<int, string> $handling_flags
 * @property array<string, int|null>|null $customer_measurements
 * @property int $quantity
 */
class InventorySuggestion extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected $hidden = ['id', 'provider_organisation_id', 'quote_request_id', 'analysis_request_id', 'inventory_item_id'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantity' => 'integer', 'source_image_public_ids' => 'array', 'candidate_item_public_ids' => 'array', 'handling_flags' => 'array', 'measurement_estimate' => 'array', 'customer_measurements' => 'array', 'requires_review' => 'boolean', 'confirmed' => 'boolean', 'reviewed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<InventoryAnalysisRequest, $this> */
    public function analysis(): BelongsTo
    {
        return $this->belongsTo(InventoryAnalysisRequest::class, 'analysis_request_id');
    }

    /** @return BelongsTo<InventoryItem, $this> */
    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}
