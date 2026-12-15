<?php

namespace App\Http\Requests\Workforce;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WorkforceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'membership_id' => [$required, 'ulid'],
            'depot_id' => ['sometimes', 'nullable', 'ulid'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:64'],
            'can_drive' => ['sometimes', 'boolean'],
            'can_load' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::in(['draft', 'active', 'suspended', 'inactive'])],
            'driving_status' => ['sometimes', Rule::in(['unverified', 'verified', 'suspended'])],
            'licence_expires_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'licence_categories' => ['sometimes', 'nullable', 'string', 'max:100'],
            'default_vehicle_id' => ['sometimes', 'nullable', 'ulid'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'organisation_id' => ['prohibited'], 'id' => ['prohibited'], 'public_id' => ['prohibited'], 'user_id' => ['prohibited'],
            'membership_public_id' => ['prohibited'], 'depot_public_id' => ['prohibited'], 'default_vehicle_public_id' => ['prohibited'],
            'created_at' => ['prohibited'], 'updated_at' => ['prohibited'],
        ];
    }
}
