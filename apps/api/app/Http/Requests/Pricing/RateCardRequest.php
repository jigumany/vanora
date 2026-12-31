<?php

namespace App\Http\Requests\Pricing;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RateCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,array<mixed>> */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:120'], 'organisation_service_id' => ['nullable', 'ulid'], 'vehicle_type_id' => ['nullable', 'ulid'], 'is_active' => ['sometimes', 'boolean'],
            'strategy' => ['required', 'in:fixed,distance,hourly,hybrid'], 'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'tax_mode' => ['required', 'in:none,exclusive,inclusive'], 'tax_rate_basis_points' => ['required', 'integer', 'min:0', 'max:100000'],
            'components' => ['required', 'array:base_charge_minor,vehicle_charge_minor,included_distance_metres,distance_rate_minor_per_km,hourly_rate_minor,minimum_duration_minutes,assistant_charge_minor,approach_distance_rate_minor_per_km,return_distance_rate_minor_per_km,stair_charge_minor_per_floor,difficult_access_surcharge_minor,same_day_surcharge_minor,weekend_surcharge_minor,out_of_hours_surcharge_minor,disassembly_charge_minor_per_item,additional_item_charge_minor,fixed_max_distance_metres'], 'components.base_charge_minor' => ['sometimes', 'integer', 'min:0', 'max:1000000000'], 'components.vehicle_charge_minor' => ['sometimes', 'integer', 'min:0', 'max:1000000000'],
            'components.included_distance_metres' => ['sometimes', 'integer', 'min:0', 'max:10000000'], 'components.distance_rate_minor_per_km' => ['required_if:strategy,distance,hybrid', 'integer', 'min:0', 'max:100000000'],
            'components.hourly_rate_minor' => ['required_if:strategy,hourly,hybrid', 'integer', 'min:0', 'max:100000000'], 'components.minimum_duration_minutes' => ['sometimes', 'integer', 'min:0', 'max:100000'], 'components.assistant_charge_minor' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'components.approach_distance_rate_minor_per_km' => ['sometimes', 'integer', 'min:0', 'max:100000000'], 'components.return_distance_rate_minor_per_km' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'components.stair_charge_minor_per_floor' => ['sometimes', 'integer', 'min:0', 'max:100000000'], 'components.difficult_access_surcharge_minor' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'components.same_day_surcharge_minor' => ['sometimes', 'integer', 'min:0', 'max:100000000'], 'components.weekend_surcharge_minor' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'components.out_of_hours_surcharge_minor' => ['sometimes', 'integer', 'min:0', 'max:100000000'], 'components.disassembly_charge_minor_per_item' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'components.additional_item_charge_minor' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'components.fixed_max_distance_metres' => ['sometimes', 'integer', 'min:1', 'max:10000000'],
            'minimum_charge_minor' => ['sometimes', 'integer', 'min:0', 'max:1000000000'], 'effective_from' => ['required', 'date'], 'effective_until' => ['nullable', 'date', 'after:effective_from'],
            'organisation_id' => ['prohibited'], 'rate_card_id' => ['prohibited'], 'id' => ['prohibited'], 'public_id' => ['prohibited'], 'version' => ['prohibited'], 'status' => ['prohibited'], 'published_at' => ['prohibited'], 'created_by' => ['prohibited']];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('currency'))) {
            $this->merge(['currency' => strtoupper($this->input('currency'))]);
        }
    }

    /** @return array<int, Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('tax_mode') === 'none' && (int) $this->input('tax_rate_basis_points', 0) !== 0) {
                $validator->errors()->add('tax_rate_basis_points', 'Tax rate must be zero when tax mode is none.');
            }
            if ($this->input('strategy') === 'fixed' && ! array_key_exists('base_charge_minor', $this->input('components', []))) {
                $validator->errors()->add('components.base_charge_minor', 'Fixed pricing requires an explicit base charge, including zero.');
            }
            if (in_array($this->input('strategy'), ['distance', 'hybrid'], true)
                && ! array_key_exists('distance_rate_minor_per_km', $this->input('components', []))) {
                $validator->errors()->add('components.distance_rate_minor_per_km', 'Distance pricing requires an explicit distance rate, including zero.');
            }
            if (in_array($this->input('strategy'), ['hourly', 'hybrid'], true)
                && ! array_key_exists('hourly_rate_minor', $this->input('components', []))) {
                $validator->errors()->add('components.hourly_rate_minor', 'Hourly pricing requires an explicit hourly rate, including zero.');
            }
            $effectiveFrom = $this->date('effective_from');
            $effectiveUntil = $this->date('effective_until');
            if ($effectiveFrom !== null && $effectiveUntil !== null && $effectiveUntil->lessThanOrEqualTo($effectiveFrom)) {
                $validator->errors()->add('effective_until', 'The effective end must be later than the effective start.');
            }
        }];
    }
}
