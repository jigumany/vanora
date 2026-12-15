<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $quotation_id
 * @property int $revision_number
 * @property string $type
 * @property string $status
 * @property string $currency
 * @property array<string, mixed> $snapshot
 * @property int $subtotal_minor
 * @property int $discount_minor
 * @property int $tax_minor
 * @property int $total_minor
 * @property int|null $rate_card_version_id
 * @property string $terms_version
 * @property string|null $customer_terms
 * @property CarbonImmutable|null $valid_until
 * @property CarbonImmutable|null $issued_at
 * @property Carbon|null $created_at
 * @property-read Collection<int, QuotationLineItem> $lineItems
 */
#[Fillable(['quotation_id', 'revision_number', 'type', 'status', 'currency', 'subtotal_minor', 'discount_minor', 'tax_minor', 'total_minor', 'rate_card_version_id', 'snapshot', 'terms_version', 'customer_terms', 'valid_until', 'issued_at', 'created_by'])]
class QuotationRevision extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['snapshot' => 'array', 'valid_until' => 'immutable_datetime', 'issued_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return HasMany<QuotationLineItem, $this> */
    public function lineItems(): HasMany
    {
        return $this->hasMany(QuotationLineItem::class)->orderBy('position');
    }

    /** @return HasMany<QuotationAcceptance, $this> */
    public function acceptances(): HasMany
    {
        return $this->hasMany(QuotationAcceptance::class);
    }
}
