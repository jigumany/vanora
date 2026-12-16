<?php

namespace App\Http\Requests\Bookings;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmBookingScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['confirmed_start_at' => ['required', 'date', 'after:now'], 'collection_window_minutes' => ['required', 'integer', 'min:15', 'max:480'], 'operational_start_at' => ['required', 'date', 'before_or_equal:confirmed_start_at'], 'duration_minutes' => ['required', 'integer', 'min:30', 'max:1440'], 'estimated_delivery_start_at' => ['nullable', 'date', 'after:confirmed_start_at'], 'estimated_delivery_end_at' => ['nullable', 'date', 'after:estimated_delivery_start_at']];
    }
}
