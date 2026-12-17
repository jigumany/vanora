<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $public_id
 * @property int|null $customer_user_id
 * @property int $provider_organisation_id
 * @property int $transport_service_id
 * @property string $channel
 * @property string $status
 * @property string $contact_name
 * @property string $contact_email
 * @property string|null $contact_phone
 * @property array<string, mixed> $journey
 * @property Carbon|null $preferred_date
 * @property string|null $preferred_time_window
 * @property string|null $instructions
 * @property array<string, mixed> $collection_access
 * @property array<string, mixed> $delivery_access
 * @property bool $inventory_confirmed
 * @property CarbonImmutable|null $guest_expires_at
 * @property CarbonImmutable|null $contact_verified_at
 * @property CarbonImmutable|null $contact_verification_expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, QuoteRequestItem> $items
 * @property-read Collection<int, QuoteRequestImage> $images
 * @property-read TransportService|null $transportService
 * @property-read Quotation|null $quotation
 */
class QuoteRequest extends Model
{
    use HasFactory,HasUlids;

    protected $guarded = [];

    protected $hidden = ['id', 'customer_user_id', 'transport_service_id', 'provider_organisation_id', 'guest_credential_hash', 'contact_verification_code_hash', 'contact_verification_expires_at'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['journey' => 'array', 'collection_access' => 'array', 'delivery_access' => 'array', 'preferred_date' => 'date', 'inventory_confirmed' => 'boolean', 'guest_expires_at' => 'immutable_datetime', 'contact_verified_at' => 'immutable_datetime', 'contact_verification_expires_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<TransportService, $this> */
    public function transportService(): BelongsTo
    {
        return $this->belongsTo(TransportService::class, 'transport_service_id');
    }

    /** @return HasMany<QuoteRequestItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(QuoteRequestItem::class);
    }

    /** @return HasMany<QuoteRequestImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(QuoteRequestImage::class);
    }

    /** @return HasMany<InventoryAnalysisRequest, $this> */
    public function inventoryAnalyses(): HasMany
    {
        return $this->hasMany(InventoryAnalysisRequest::class, 'quote_request_id');
    }
}
