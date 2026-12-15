<?php

namespace App\Http\Requests\Compliance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DocumentTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return ['code' => [$creating ? 'required' : 'prohibited', 'string', 'max:64', 'regex:/^[a-z][a-z0-9-]*$/', Rule::unique('compliance_document_types', 'code')],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:120'], 'applies_to' => [$creating ? 'required' : 'sometimes', 'in:organisation,vehicle,workforce'],
            'is_required' => ['sometimes', 'boolean'], 'is_active' => ['sometimes', 'boolean'], 'organisation_id' => ['prohibited'], 'id' => ['prohibited'], 'public_id' => ['prohibited'],
            'created_at' => ['prohibited'], 'updated_at' => ['prohibited']];
    }
}
