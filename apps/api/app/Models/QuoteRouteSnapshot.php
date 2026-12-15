<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** @property string $public_id @property int $provider_organisation_id @property int $quote_request_id @property string $route_kind @property string $input_hash @property array<string,mixed> $origin @property array<string,mixed> $destination @property string $provider @property string $source @property string $status @property int|null $distance_metres @property int|null $duration_seconds @property array<string,mixed> $assumptions @property \Carbon\CarbonImmutable|null $calculated_at @property \Carbon\CarbonImmutable|null $expires_at @property \Illuminate\Support\Carbon|null $created_at */
class QuoteRouteSnapshot extends Model
{
    use HasUlids;

    protected $guarded = ['id', 'public_id', 'provider_organisation_id', 'quote_request_id'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['origin' => 'encrypted:array', 'destination' => 'encrypted:array', 'assumptions' => 'array',
            'calculated_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime'];
    }
}
