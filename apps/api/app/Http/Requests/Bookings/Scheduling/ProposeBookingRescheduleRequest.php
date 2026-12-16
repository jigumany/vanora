<?php

namespace App\Http\Requests\Bookings\Scheduling;

use Illuminate\Foundation\Http\FormRequest;

class ProposeBookingRescheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return ['proposed_start_at' => ['required', 'date', 'after:now'], 'duration_minutes' => ['required', 'integer', 'min:30', 'max:1440']];
    }
}
