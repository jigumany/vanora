<?php

namespace App\Http\Requests\Catalogues;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VehicleTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'code' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'string', 'max:64', 'regex:/^[a-z][a-z0-9-]*$/', Rule::unique('vehicle_types', 'code')],
            'name' => [$required, 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
            'display_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'organisation_id' => ['prohibited'], 'public_id' => ['prohibited'], 'id' => ['prohibited'],
            'internal_length_mm' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:30000'],
            'internal_width_mm' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000'],
            'internal_height_mm' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000'],
            'door_width_mm' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000'],
            'door_height_mm' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000'],
            'indicative_payload_grams' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000000'],
            'defaults_are_estimates' => ['prohibited'],
        ];
    }
}
