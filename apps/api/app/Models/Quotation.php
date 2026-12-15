<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $public_id
 * @property int $provider_organisation_id
 * @property int $quote_request_id
 * @property string $quote_number
 * @property int $latest_revision
 * @property string $status
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property-read QuoteRequest $quoteRequest
 * @property-read Collection<int, QuotationRevision> $revisions
 * @property-read QuotationRevision|null $latestRevision
 */
#[Fillable(['provider_organisation_id', 'quote_request_id', 'quote_number', 'latest_revision', 'status', 'created_by'])]
class Quotation extends Model
{
    use HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'provider_organisation_id');
    }

    /** @return BelongsTo<QuoteRequest, $this> */
    public function quoteRequest(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class);
    }

    /** @return HasMany<QuotationRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(QuotationRevision::class)->orderBy('revision_number');
    }

    /** @return HasMany<QuotationAcceptance, $this> */
    public function acceptances(): HasMany
    {
        return $this->hasMany(QuotationAcceptance::class);
    }
}
