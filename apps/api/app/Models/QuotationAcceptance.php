<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $quotation_id
 * @property int $quotation_revision_id
 * @property int|null $customer_user_id
 * @property int $accepted_amount_minor
 * @property string $currency
 * @property string $terms_version
 * @property CarbonImmutable $accepted_at
 */
#[Fillable(['quotation_id', 'quotation_revision_id', 'customer_user_id', 'accepted_amount_minor', 'currency', 'terms_version', 'accepted_at'])]
class QuotationAcceptance extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['accepted_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<QuotationRevision, $this> */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(QuotationRevision::class, 'quotation_revision_id');
    }
}
