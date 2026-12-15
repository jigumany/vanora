<?php

namespace App\Http\Requests\Availability;

use Illuminate\Foundation\Http\FormRequest;

class WorkingIntervalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'weekday' => ['required', 'integer', 'between:0,6'],
            'starts_at_local' => ['required', 'date_format:H:i'],
            'ends_at_local' => ['required', 'date_format:H:i', 'different:starts_at_local'],
            'overnight' => ['required', 'boolean'],
            'timezone' => ['sometimes', 'timezone'],
            'effective_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'effective_until' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
            'is_active' => ['sometimes', 'boolean'],
            'organisation_id' => ['prohibited'], 'resource_id' => ['prohibited'], 'resource_type' => ['prohibited'],
            'id' => ['prohibited'], 'public_id' => ['prohibited'], 'created_at' => ['prohibited'], 'updated_at' => ['prohibited'],
        ];
    }
}
