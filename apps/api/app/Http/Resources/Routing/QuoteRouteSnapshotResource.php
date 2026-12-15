<?php

namespace App\Http\Resources\Routing;

use App\Models\QuoteRouteSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin QuoteRouteSnapshot */
final class QuoteRouteSnapshotResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray($request): array
    {
        return ['id' => $this->public_id, 'route_kind' => $this->route_kind,
            'provider' => $this->provider, 'source' => $this->source, 'status' => $this->status,
            'distance_metres' => $this->distance_metres, 'duration_seconds' => $this->duration_seconds,
            'assumptions' => $this->assumptions,
            'calculated_at' => $this->calculated_at === null ? null : CarbonImmutable::parse((string) $this->calculated_at)->toISOString(),
            'expires_at' => $this->expires_at === null ? null : CarbonImmutable::parse((string) $this->expires_at)->toISOString()];
    }
}
