<?php

namespace App\Http\Requests\Bookings\Scheduling;

use Illuminate\Foundation\Http\FormRequest;

class EstimateOperationalDurationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return ['operational_start_at' => ['required', 'date', 'after:now'], 'approach_seconds' => ['required', 'integer', 'min:0', 'max:86400'], 'loading_seconds' => ['required', 'integer', 'min:0', 'max:86400'], 'loaded_journey_seconds' => ['nullable', 'integer', 'min:1', 'max:86400'], 'unloading_seconds' => ['required', 'integer', 'min:0', 'max:86400'], 'return_journey_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'], 'access_seconds' => ['sometimes', 'integer', 'min:0', 'max:86400'], 'buffer_seconds' => ['sometimes', 'integer', 'min:0', 'max:86400']];
    }
}
