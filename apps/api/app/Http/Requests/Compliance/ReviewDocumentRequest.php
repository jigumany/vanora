<?php

namespace App\Http\Requests\Compliance;

use Illuminate\Foundation\Http\FormRequest;

class ReviewDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['decision' => ['required', 'in:verified,rejected'], 'reason' => ['required_if:decision,rejected', 'nullable', 'string', 'max:1000'],
            'expires_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'id' => ['prohibited'], 'public_id' => ['prohibited'],
            'reviewed_by' => ['prohibited'], 'reviewed_at' => ['prohibited'], 'status' => ['prohibited'], 'organisation_id' => ['prohibited']];
    }
}
