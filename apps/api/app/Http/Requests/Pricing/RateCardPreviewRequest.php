<?php

namespace App\Http\Requests\Pricing;

use Illuminate\Foundation\Http\FormRequest;

final class RateCardPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'distance_metres' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'duration_seconds' => ['sometimes', 'integer', 'min:0', 'max:604800'],
            'loading_duration_seconds' => ['sometimes', 'integer', 'min:0', 'max:86400'],
            'unloading_duration_seconds' => ['sometimes', 'integer', 'min:0', 'max:86400'],
            'assistant_count' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'discount_minor' => ['sometimes', 'integer', 'min:0', 'max:1000000000'],
            'discount_basis_points' => ['sometimes', 'integer', 'min:0', 'max:10000'],
        ];
    }
}
