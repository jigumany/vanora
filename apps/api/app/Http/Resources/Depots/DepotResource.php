<?php

namespace App\Http\Resources\Depots;

use App\Models\Depot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Depot */
class DepotResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id, 'name' => $this->name, 'reference' => $this->reference,
            'address_line_1' => $this->address_line_1, 'address_line_2' => $this->address_line_2,
            'city' => $this->city, 'county' => $this->county, 'postcode' => $this->postcode,
            'country_code' => $this->country_code, 'timezone' => $this->timezone,
            'contact_email' => $this->contact_email, 'contact_phone' => $this->contact_phone,
            'status' => $this->status->value, 'is_primary' => $this->is_primary,
            'longitude' => $this->longitude, 'latitude' => $this->latitude,
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
        ];
    }
}
