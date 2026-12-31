<?php

namespace App\Http\Requests\Geography;

use Illuminate\Foundation\Http\FormRequest;

class CoverageRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $location = fn (string $key): array => is_array($this->input($key)) ? array_merge($this->input($key), ['postcode' => strtoupper(preg_replace('/\s+/', '', (string) ($this->input($key.'.postcode') ?? '')))]) : [];
        $this->merge(['collection' => $location('collection'), 'delivery' => $location('delivery')]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = ['service_id' => ['required', 'ulid']];
        $rules['organisation_id'] = ['prohibited'];
        $rules['id'] = ['prohibited'];
        foreach (['collection', 'delivery'] as $point) {
            $rules[$point] = ['required', 'array'];
            $rules[$point.'.longitude'] = ['sometimes', 'required_with:'.$point.'.latitude', 'numeric', 'between:-180,180'];
            $rules[$point.'.latitude'] = ['sometimes', 'required_with:'.$point.'.longitude', 'numeric', 'between:-90,90'];
            $rules[$point.'.postcode'] = ['required', 'string', 'max:7', 'regex:/^(GIR0AA|[A-Z]{1,2}[0-9][A-Z0-9]?[0-9][A-Z]{2})$/'];
        }

        return $rules;
    }
}
