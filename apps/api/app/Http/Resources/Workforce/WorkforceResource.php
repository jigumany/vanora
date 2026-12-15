<?php

namespace App\Http\Resources\Workforce;

use App\Models\WorkforceProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WorkforceProfile */
class WorkforceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->public_id, 'membership_id' => $this->membership_public_id,
            'depot_id' => $this->depot_public_id, 'reference' => $this->reference,
            'can_drive' => $this->can_drive, 'can_load' => $this->can_load,
            'status' => $this->status, 'driving_status' => $this->driving_status,
            'licence_categories' => $this->licence_categories, 'licence_expires_on' => $this->licence_expires_on,
            'default_vehicle_id' => $this->default_vehicle_public_id, 'notes' => $this->notes];
    }
}
