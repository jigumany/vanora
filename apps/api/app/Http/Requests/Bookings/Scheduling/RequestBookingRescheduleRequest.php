<?php

namespace App\Http\Requests\Bookings\Scheduling;

use Illuminate\Foundation\Http\FormRequest;

class RequestBookingRescheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return ['requested_start_at' => ['required', 'date', 'after:now'], 'reason' => ['required', 'string', 'min:8', 'max:1000']];
    }
}
