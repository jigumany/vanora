<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $public_id
 * @property int $rate_card_id
 * @property int $version
 * @property string $status
 * @property 'fixed'|'distance'|'hourly'|'hybrid' $strategy
 * @property string $currency
 * @property array<string, int|bool> $components
 * @property 'none'|'exclusive'|'inclusive' $tax_mode
 * @property int $tax_rate_basis_points
 * @property int $minimum_charge_minor
 * @property CarbonImmutable|null $effective_from
 * @property CarbonImmutable|null $effective_until
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $retired_at
 * @property-read RateCard|null $rateCard
 */
class RateCardVersion extends Model
{
    use HasUlids;

    protected $guarded = ['id', 'public_id', 'rate_card_id', 'version', 'created_by', 'created_at', 'updated_at', 'published_at', 'retired_at'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['components' => 'array', 'version' => 'integer', 'tax_rate_basis_points' => 'integer', 'minimum_charge_minor' => 'integer', 'effective_from' => 'immutable_datetime', 'effective_until' => 'immutable_datetime', 'published_at' => 'immutable_datetime', 'retired_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<RateCard, $this> */
    public function rateCard(): BelongsTo
    {
        return $this->belongsTo(RateCard::class);
    }
}
