<?php

namespace App\Http\Resources\Geography;

use App\Models\ServiceArea;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ServiceArea */
class ServiceAreaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->public_id, 'name' => $this->name, 'coverage_type' => $this->coverage_type,
            'purpose' => $this->purpose, 'is_active' => $this->is_active, 'depot_id' => $this->depot_public_id,
            'radius_metres' => $this->radius_metres, 'postcode_pattern' => $this->postcode_pattern,
            'polygon_geojson' => $this->polygon_geojson];
    }
}
