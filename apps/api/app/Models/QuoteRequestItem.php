<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $public_id
 * @property int|null $inventory_item_id
 * @property int|null $inventory_variant_id
 * @property int $quote_request_id
 * @property string $source
 * @property string $snapshot_name
 * @property string|null $snapshot_code
 * @property array<string, mixed> $snapshot
 * @property int $quantity
 * @property int|null $length_mm
 * @property int|null $width_mm
 * @property int|null $height_mm
 * @property int|null $weight_grams
 * @property bool $weight_known
 * @property string $measurement_source
 * @property bool $stackable
 * @property bool $fragile
 * @property bool $requires_disassembly
 * @property array<int, string> $handling_requirements
 * @property bool $manual_review_required
 * @property Carbon|null $updated_at
 * @property-read QuoteRequest|null $request
 */
class QuoteRequestItem extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected $hidden = ['id', 'inventory_item_id', 'inventory_variant_id', 'quote_request_id'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['snapshot' => 'array', 'handling_requirements' => 'array', 'weight_known' => 'boolean', 'stackable' => 'boolean', 'fragile' => 'boolean', 'requires_disassembly' => 'boolean', 'manual_review_required' => 'boolean'];
    }

    /** @return BelongsTo<QuoteRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class, 'quote_request_id');
    }
}
