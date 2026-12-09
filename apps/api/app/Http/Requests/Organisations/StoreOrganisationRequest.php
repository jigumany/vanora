<?php

namespace App\Http\Requests\Organisations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrganisationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'slug' => ['required', 'alpha_dash:ascii', 'max:160', Rule::unique('organisations', 'slug')->ignore($this->route('organisation'), 'public_id')],
            'type' => ['required', Rule::in(['independent_operator', 'transport_company'])],
            'contact_email' => ['nullable', 'email:rfc', 'max:254'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
        ];
    }
}
