<?php

namespace App\Http\Requests\Bookings\Changes;

use Illuminate\Foundation\Http\FormRequest;

class IssueBookingChangeOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:8', 'max:1000'], 'scope_changes' => ['required', 'array', 'min:1', 'max:30'], 'adjustment_minor' => ['required', 'integer', 'between:-1000000000,1000000000'], 'tax_adjustment_minor' => ['sometimes', 'integer', 'between:-1000000000,1000000000'], 'expires_at' => ['nullable', 'date', 'after:now', 'before:'.now()->addDays(30)->toIso8601String()]];
    }
}
