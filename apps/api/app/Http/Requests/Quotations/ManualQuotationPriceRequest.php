<?php

namespace App\Http\Requests\Quotations;

use Illuminate\Foundation\Http\FormRequest;

final class ManualQuotationPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'amount_minor' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'tax_minor' => ['sometimes', 'integer', 'min:0', 'max:1000000000'],
            'tax_mode' => ['required', 'in:none,exclusive'],
            'description' => ['required', 'string', 'max:240'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }
}
