<?php

namespace App\Http\Resources\Organisations;

use App\Http\Resources\Catalogues\TransportServiceResource;
use App\Http\Resources\Catalogues\VehicleTypeResource;
use App\Models\OrganisationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OrganisationService */
class OrganisationServiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id, 'service' => new TransportServiceResource($this->transportService),
            'is_enabled' => $this->is_enabled, 'effective_enabled' => $this->is_enabled && $this->transportService->is_active,
            'public_description' => $this->public_description, 'minimum_notice_minutes' => $this->minimum_notice_minutes,
            'website_visible' => $this->website_visible,
            'website_title' => $this->website_title, 'website_display_order' => $this->website_display_order,
            'maximum_advance_days' => $this->maximum_advance_days, 'minimum_crew_size' => $this->minimum_crew_size,
            'additional_labour_available' => $this->additional_labour_available, 'manual_review_required' => $this->manual_review_required,
            'same_day_accepted' => $this->same_day_accepted,
            'vehicle_types' => $this->vehicleTypes->map(function ($type) use ($request): array {
                $vehicle = (new VehicleTypeResource($type))->toArray($request);
                $pivot = $type->getRelation('pivot');
                $equipment = $pivot->getAttribute('website_equipment');
                if (is_string($equipment)) {
                    $equipment = json_decode($equipment, true);
                }

                return $vehicle + [
                    'website_title' => $pivot->getAttribute('website_title'),
                    'website_capacity_label' => $pivot->getAttribute('website_capacity_label'),
                    'website_description' => $pivot->getAttribute('website_description'),
                    'website_equipment' => is_array($equipment) ? array_values(array_filter($equipment, 'is_string')) : [],
                    'website_display_order' => (int) $pivot->getAttribute('website_display_order'),
                ];
            }),
        ];
    }
}
