<?php

namespace App\Http\Requests\Geography;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceAreaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('postcode_pattern'))) {
            $this->merge(['postcode_pattern' => strtoupper(preg_replace('/\s+/', '', $this->input('postcode_pattern')))]);
        }
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $radiusRequired = $this->isMethod('POST') ? 'required_if:coverage_type,radius' : 'sometimes';
        $postcodeRequired = $this->isMethod('POST') ? 'required_if:coverage_type,postcode' : 'sometimes';
        $polygonRequired = $this->isMethod('POST') ? 'required_if:coverage_type,polygon' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:120'],
            'coverage_type' => [$required, Rule::in(['radius', 'postcode', 'polygon'])],
            'purpose' => [$required, Rule::in(['collection', 'delivery', 'both'])],
            'is_active' => ['sometimes', 'boolean'],
            'depot_id' => [$radiusRequired, 'nullable', 'ulid'],
            'radius_metres' => [$radiusRequired, 'nullable', 'integer', 'min:1', 'max:1000000'],
            'postcode_pattern' => [$postcodeRequired, 'nullable', 'string', 'max:8', 'regex:/^([A-Z]{1,2}[0-9][A-Z0-9]?|GIR0AA|[A-Z]{1,2}[0-9][A-Z0-9]?[0-9][A-Z]{2})$/'],
            'polygon_geojson' => [$polygonRequired, 'nullable', 'array'],
            'polygon_geojson.type' => [$polygonRequired, 'in:Polygon'],
            'polygon_geojson.coordinates' => [$polygonRequired, 'array'],
            'organisation_id' => ['prohibited'], 'id' => ['prohibited'], 'public_id' => ['prohibited'], 'polygon' => ['prohibited'],
            'depot_public_id' => ['prohibited'], 'created_at' => ['prohibited'], 'updated_at' => ['prohibited'],
        ];
    }
}
