<?php

namespace App\Http\Resources\Fleet;

use App\Models\EquipmentType;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Vehicle */
class VehicleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->public_id, 'registration_number' => $this->registration_number,
            'status' => $this->status, 'vehicle_type_id' => $this->vehicle_type_public_id,
            'website_visible' => $this->website_visible,
            'depot_id' => $this->depot_public_id, 'manufacturer' => $this->manufacturer,
            'model' => $this->model, 'model_year' => $this->model_year,
            'reference' => $this->reference, 'internal_length_mm' => $this->internal_length_mm,
            'internal_width_mm' => $this->internal_width_mm, 'internal_height_mm' => $this->internal_height_mm,
            'door_width_mm' => $this->door_width_mm, 'door_height_mm' => $this->door_height_mm,
            'usable_payload_grams' => $this->usable_payload_grams, 'gross_vehicle_weight_grams' => $this->gross_vehicle_weight_grams,
            'capacity_verified' => $this->capacity_verified, 'notes' => $this->notes,
            'equipment' => $this->whenLoaded('equipmentTypes', fn () => $this->equipmentTypes->map(fn (EquipmentType $type) => [
                'id' => $type->public_id, 'quantity' => $type->pivot->getAttribute('quantity'), 'notes' => $type->pivot->getAttribute('notes'),
            ]))];
    }
}
