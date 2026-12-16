<?php

namespace App\Http\Requests\Reservations;

use Illuminate\Foundation\Http\FormRequest;

class CreateBookingReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return ['resources' => ['required', 'array', 'min:1', 'max:12'], 'resources.*.type' => ['required', 'in:vehicle,workforce'], 'resources.*.role' => ['nullable', 'in:driver,assistant'], 'resources.*.id' => ['required', 'ulid', 'distinct'], 'starts_at' => ['required', 'date', 'after:now'], 'ends_at' => ['required', 'date', 'after:starts_at']];
    }
}
