<?php

namespace App\Http\Requests\Availability;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AvailabilityExceptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(['available', 'unavailable'])],
            'reason' => ['required', 'string', 'max:120'],
            'starts_at' => ['required', 'date', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s.v\Z,Y-m-d\TH:i:s\Z'],
            'ends_at' => ['required', 'date', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s.v\Z,Y-m-d\TH:i:s\Z', 'after:starts_at'],
            'organisation_id' => ['prohibited'], 'resource_id' => ['prohibited'], 'resource_type' => ['prohibited'],
            'id' => ['prohibited'], 'public_id' => ['prohibited'], 'created_at' => ['prohibited'], 'updated_at' => ['prohibited'],
        ];
    }
}
