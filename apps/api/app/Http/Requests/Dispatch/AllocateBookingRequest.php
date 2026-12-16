<?php

namespace App\Http\Requests\Dispatch;

use Illuminate\Foundation\Http\FormRequest;

class AllocateBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return ['vehicle_id' => ['required', 'ulid'], 'driver_id' => ['required', 'ulid'], 'assistant_ids' => ['sometimes', 'array', 'max:8'], 'assistant_ids.*' => ['required', 'ulid', 'distinct'], 'reason' => ['nullable', 'string', 'max:1000'], 'manual_capacity_override' => ['sometimes', 'boolean']];
    }
}
