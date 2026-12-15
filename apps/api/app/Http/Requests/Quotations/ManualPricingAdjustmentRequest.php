<?php

namespace App\Http\Requests\Quotations;

use Illuminate\Foundation\Http\FormRequest;

final class ManualPricingAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['amount_minor' => ['required', 'integer', 'between:-1000000000,1000000000', 'not_in:0'],
            'description' => ['required', 'string', 'max:240'], 'reason' => ['required', 'string', 'min:10', 'max:500']];
    }
}
