<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** @property string $public_id */
class QuoteRequestImage extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected $hidden = ['id', 'provider_organisation_id', 'quote_request_id', 'uploaded_by_user_id', 'disk', 'original_storage_key', 'prepared_storage_key', 'thumbnail_storage_key', 'content_sha256'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['file_size_bytes' => 'integer', 'width_px' => 'integer', 'height_px' => 'integer', 'original_retention_expires_at' => 'immutable_datetime', 'prepared_retention_expires_at' => 'immutable_datetime', 'deleted_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<QuoteRequest, $this> */
    public function quoteRequest(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class, 'quote_request_id');
    }

    /** @return BelongsToMany<InventoryAnalysisRequest, $this> */
    public function analyses(): BelongsToMany
    {
        return $this->belongsToMany(InventoryAnalysisRequest::class, 'inventory_analysis_images', 'quote_request_image_id', 'analysis_request_id');
    }
}
