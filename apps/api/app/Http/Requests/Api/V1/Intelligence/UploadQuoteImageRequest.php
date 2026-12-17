<?php

namespace App\Http\Requests\Api\V1\Intelligence;

use Illuminate\Foundation\Http\FormRequest;

final class UploadQuoteImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Resource ownership, guest credentials, and tenant permissions are checked by the controller action.
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['image' => ['required', 'file']];
    }
}
