<?php

namespace App\Http\Requests\Organisations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrganisationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'slug' => ['sometimes', 'required', 'alpha_dash:ascii', 'max:160', Rule::unique('organisations', 'slug')->ignore($this->route('organisation'), 'public_id')],
            'type' => ['sometimes', 'required', Rule::in(['independent_operator', 'transport_company'])],
            'contact_email' => ['sometimes', 'nullable', 'email:rfc', 'max:254'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:32'],
        ];
    }

    public function after(): array
    {
        return [function ($validator): void {
            if ($this->isMethod('PATCH') && $this->isJson() && $this->json()->count() === 0) {
                $validator->errors()->add('body', 'At least one organisation field must be provided.');
            }
        }];
    }
}
