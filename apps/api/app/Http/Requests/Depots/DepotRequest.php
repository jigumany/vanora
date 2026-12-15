<?php

namespace App\Http\Requests\Depots;

use App\Enums\DepotStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DepotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('postcode'))) {
            $postcode = preg_replace('/\s+/', '', strtoupper($this->input('postcode')));
            $this->merge(['postcode' => strlen($postcode) >= 5 ? substr($postcode, 0, -3).' '.substr($postcode, -3) : $postcode]);
        }
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:120'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:64'],
            'address_line_1' => [$required, 'string', 'max:180'],
            'address_line_2' => ['sometimes', 'nullable', 'string', 'max:180'],
            'city' => [$required, 'string', 'max:120'],
            'county' => ['sometimes', 'nullable', 'string', 'max:120'],
            'postcode' => [$required, 'string', 'max:12', 'regex:/^(GIR 0AA|[A-Z]{1,2}[0-9][A-Z0-9]? [0-9][A-Z]{2})$/'],
            'country_code' => ['sometimes', 'in:GB'],
            'timezone' => ['sometimes', 'timezone'],
            'contact_email' => ['sometimes', 'nullable', 'email', 'max:254'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'status' => ['sometimes', Rule::enum(DepotStatus::class)],
            'is_primary' => ['sometimes', 'boolean'],
            'longitude' => ['required_with:latitude', 'nullable', 'numeric', 'between:-180,180'],
            'latitude' => ['required_with:longitude', 'nullable', 'numeric', 'between:-90,90'],
            'organisation_id' => ['prohibited'], 'location' => ['prohibited'], 'id' => ['prohibited'], 'public_id' => ['prohibited'],
            'created_at' => ['prohibited'], 'updated_at' => ['prohibited'],
        ];
    }
}
