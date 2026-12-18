<?php

namespace App\Http\Requests\Organisations;

use Illuminate\Foundation\Http\FormRequest;

class ConfigureServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'service_id' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'ulid'],
            'is_enabled' => ['sometimes', 'boolean'],
            'website_visible' => ['sometimes', 'boolean'],
            'public_description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'website_title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'website_display_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'minimum_notice_minutes' => ['sometimes', 'integer', 'min:0', 'max:525600'],
            'maximum_advance_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:3650'],
            'minimum_crew_size' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'additional_labour_available' => ['sometimes', 'boolean'],
            'manual_review_required' => ['sometimes', 'boolean'],
            'same_day_accepted' => ['sometimes', 'boolean'],
            'vehicle_type_ids' => ['sometimes', 'array', 'max:100'],
            'vehicle_type_ids.*' => ['required', 'ulid', 'distinct'],
            'vehicle_type_cards' => ['sometimes', 'array', 'max:100'],
            'vehicle_type_cards.*' => ['required', 'array:id,title,capacity_label,description,equipment,display_order'],
            'vehicle_type_cards.*.id' => ['required', 'ulid', 'distinct'],
            'vehicle_type_cards.*.title' => ['nullable', 'string', 'max:160'],
            'vehicle_type_cards.*.capacity_label' => ['nullable', 'string', 'max:160'],
            'vehicle_type_cards.*.description' => ['nullable', 'string', 'max:2000'],
            'vehicle_type_cards.*.equipment' => ['nullable', 'array', 'max:12'],
            'vehicle_type_cards.*.equipment.*' => ['required', 'string', 'max:80', 'distinct'],
            'vehicle_type_cards.*.display_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'organisation_id' => ['prohibited'], 'transport_service_id' => ['prohibited'],
            'public_id' => ['prohibited'], 'id' => ['prohibited'], 'created_at' => ['prohibited'], 'updated_at' => ['prohibited'],
        ];
    }
}
