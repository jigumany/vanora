<?php

namespace App\Http\Requests\Compliance;

use Illuminate\Foundation\Http\FormRequest;

class UploadDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $expiry = ['sometimes', 'nullable', 'date_format:Y-m-d'];
        if ($this->filled('issued_on')) {
            $expiry[] = 'after_or_equal:issued_on';
        }

        return ['document_type_id' => ['required', 'ulid'], 'subject_type' => ['required', 'in:organisation,vehicle,workforce'],
            'subject_id' => ['required', 'ulid'], 'file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'],
            'issued_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'expires_on' => $expiry,
            'organisation_id' => ['prohibited'], 'storage_key' => ['prohibited'], 'status' => ['prohibited'],
            'id' => ['prohibited'], 'public_id' => ['prohibited'], 'superseded_by_id' => ['prohibited'], 'reviewed_by' => ['prohibited'], 'reviewed_at' => ['prohibited']];
    }
}
