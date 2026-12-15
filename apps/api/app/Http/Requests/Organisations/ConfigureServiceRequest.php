<?php

namespace App\Http\Requests\Organisations;

use Illuminate\Foundation\Http\FormRequest;

class ConfigureServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'service_id' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'ulid'],
            'is_enabled' => ['sometimes', 'boolean'],
            'public_description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'minimum_notice_minutes' => ['sometimes', 'integer', 'min:0', 'max:525600'],
            'maximum_advance_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:3650'],
            'minimum_crew_size' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'additional_labour_available' => ['sometimes', 'boolean'],
            'manual_review_required' => ['sometimes', 'boolean'],
            'same_day_accepted' => ['sometimes', 'boolean'],
            'vehicle_type_ids' => ['sometimes', 'array', 'max:100'],
            'vehicle_type_ids.*' => ['required', 'ulid', 'distinct'],
            'organisation_id' => ['prohibited'], 'transport_service_id' => ['prohibited'],
            'public_id' => ['prohibited'], 'id' => ['prohibited'], 'created_at' => ['prohibited'], 'updated_at' => ['prohibited'],
        ];
    }
}
