<?php

namespace App\Http\Resources\Catalogues;

use App\Models\VehicleType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin VehicleType */
class VehicleTypeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id, 'code' => $this->code, 'name' => $this->name,
            'description' => $this->description, 'is_active' => $this->is_active, 'display_order' => $this->display_order,
            'internal_length_mm' => $this->internal_length_mm, 'internal_width_mm' => $this->internal_width_mm,
            'internal_height_mm' => $this->internal_height_mm, 'door_width_mm' => $this->door_width_mm,
            'door_height_mm' => $this->door_height_mm, 'indicative_payload_grams' => $this->indicative_payload_grams,
            'defaults_are_estimates' => true,
        ];
    }
}
