<?php

namespace App\Http\Requests\Catalogues;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransportServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'code' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'string', 'max:64', 'regex:/^[a-z][a-z0-9-]*$/', Rule::unique('transport_services', 'code')],
            'name' => [$required, 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
            'display_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'organisation_id' => ['prohibited'], 'public_id' => ['prohibited'], 'id' => ['prohibited'],

        ];
    }
}
