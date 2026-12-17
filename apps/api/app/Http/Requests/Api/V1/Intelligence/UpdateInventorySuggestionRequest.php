<?php

namespace App\Http\Requests\Api\V1\Intelligence;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateInventorySuggestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Resource ownership, guest credentials, and tenant permissions are checked by the controller action.
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'string', 'min:1', 'max:180'], 'quantity' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'catalogue_item_id' => ['sometimes', 'nullable', 'string', 'size:26'], 'include' => ['sometimes', 'boolean'],
            'duplicate_resolution' => ['sometimes', 'in:distinct,same_item,exclude'],
            'customer_measurements' => ['sometimes', 'nullable', 'array:length_mm,width_mm,height_mm,weight_grams'],
            'customer_measurements.length_mm' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            'customer_measurements.width_mm' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            'customer_measurements.height_mm' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            'customer_measurements.weight_grams' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000000'],
            'handling_flags' => ['sometimes', 'array', 'max:8'], 'handling_flags.*' => ['in:fragile,bulky,heavy,disassembly,unknown'],
        ];
    }
}
