<?php

namespace App\Http\Requests\Workforce;

use Illuminate\Foundation\Http\FormRequest;

class VehicleAuthorisationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['vehicles' => ['required', 'array', 'max:100'], 'vehicles.*.id' => ['required', 'ulid', 'distinct'],
            'vehicles.*.effective_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'vehicles.*.expires_on' => ['sometimes', 'nullable', 'date_format:Y-m-d']];
    }
}
