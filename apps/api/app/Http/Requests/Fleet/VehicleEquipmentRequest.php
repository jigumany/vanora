<?php

namespace App\Http\Requests\Fleet;

use Illuminate\Foundation\Http\FormRequest;

class VehicleEquipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['equipment' => ['present', 'array', 'max:100'], 'equipment.*.id' => ['required', 'ulid', 'distinct'],
            'equipment.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'equipment.*.notes' => ['sometimes', 'nullable', 'string', 'max:500'],
            'organisation_id' => ['prohibited'], 'vehicle_id' => ['prohibited'], 'id' => ['prohibited'], 'public_id' => ['prohibited']];
    }
}
