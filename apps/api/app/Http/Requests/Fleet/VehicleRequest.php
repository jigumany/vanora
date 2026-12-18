<?php

namespace App\Http\Requests\Fleet;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('registration_number'))) {
            $this->merge(['registration_number' => strtoupper(preg_replace('/\s+/', '', $this->input('registration_number')))]);
        }
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'vehicle_type_id' => [$required, 'ulid'],
            'depot_id' => ['sometimes', 'nullable', 'ulid'],
            'registration_number' => [$required, 'string', 'max:24', 'regex:/^[A-Z0-9-]+$/'],
            'manufacturer' => ['sometimes', 'nullable', 'string', 'max:120'],
            'model' => ['sometimes', 'nullable', 'string', 'max:120'],
            'model_year' => ['sometimes', 'nullable', 'integer', 'between:1900,2100'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:64'],
            'status' => ['sometimes', Rule::in(['draft', 'active', 'inactive', 'maintenance', 'retired'])],
            'capacity_verified' => ['sometimes', 'boolean'],
            'website_visible' => ['sometimes', 'boolean'],
            'internal_length_mm' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'internal_width_mm' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'internal_height_mm' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'door_width_mm' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'door_height_mm' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'usable_payload_grams' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'gross_vehicle_weight_grams' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'organisation_id' => ['prohibited'], 'id' => ['prohibited'], 'public_id' => ['prohibited'],
            'vehicle_type_public_id' => ['prohibited'], 'depot_public_id' => ['prohibited'],
            'created_at' => ['prohibited'], 'updated_at' => ['prohibited'],
        ];
    }
}
