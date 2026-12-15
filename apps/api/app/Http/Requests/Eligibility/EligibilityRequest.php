<?php

namespace App\Http\Requests\Eligibility;

use Illuminate\Foundation\Http\FormRequest;

class EligibilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['collection', 'delivery'] as $point) {
            if (is_array($this->input($point))) {
                $this->merge([$point => array_merge($this->input($point), ['postcode' => strtoupper(preg_replace('/\s+/', '', (string) ($this->input($point.'.postcode') ?? '')))])]);
            }
        }
    }

    public function rules(): array
    {
        return ['service_id' => ['required', 'ulid'], 'vehicle_id' => ['required', 'ulid'], 'driver_id' => ['required', 'ulid'],
            'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'],
            'collection' => ['required', 'array'], 'delivery' => ['required', 'array'],
            'crew_ids' => ['sometimes', 'array', 'max:20'], 'crew_ids.*' => ['required', 'ulid', 'distinct'],
            'collection.longitude' => ['required', 'numeric', 'between:-180,180'], 'collection.latitude' => ['required', 'numeric', 'between:-90,90'], 'collection.postcode' => ['required', 'string', 'max:7', 'regex:/^(GIR0AA|[A-Z]{1,2}[0-9][A-Z0-9]?[0-9][A-Z]{2})$/'],
            'delivery.longitude' => ['required', 'numeric', 'between:-180,180'], 'delivery.latitude' => ['required', 'numeric', 'between:-90,90'], 'delivery.postcode' => ['required', 'string', 'max:7', 'regex:/^(GIR0AA|[A-Z]{1,2}[0-9][A-Z0-9]?[0-9][A-Z]{2})$/'],
            'organisation_id' => ['prohibited'], 'id' => ['prohibited'], 'public_id' => ['prohibited']];
    }
}
