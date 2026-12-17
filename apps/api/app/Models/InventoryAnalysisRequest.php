<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $public_id
 * @property Carbon|null $created_at
 * @property Carbon|null $completed_at
 */
class InventoryAnalysisRequest extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected $hidden = ['id', 'provider_organisation_id', 'quote_request_id', 'idempotency_key_hash', 'provider_request_reference'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['input_version' => 'integer', 'attempt_count' => 'integer', 'input_tokens' => 'integer', 'output_tokens' => 'integer', 'estimated_cost_microusd' => 'integer', 'result_summary' => 'array', 'started_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<QuoteRequest, $this> */
    public function quoteRequest(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class, 'quote_request_id');
    }

    /** @return BelongsToMany<QuoteRequestImage, $this> */
    public function images(): BelongsToMany
    {
        return $this->belongsToMany(QuoteRequestImage::class, 'inventory_analysis_images', 'analysis_request_id', 'quote_request_image_id');
    }

    /** @return HasMany<InventorySuggestion, $this> */
    public function suggestions(): HasMany
    {
        return $this->hasMany(InventorySuggestion::class, 'analysis_request_id');
    }
}
