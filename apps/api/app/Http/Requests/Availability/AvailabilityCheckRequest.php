<?php

namespace App\Http\Requests\Availability;

use Illuminate\Foundation\Http\FormRequest;

class AvailabilityCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'starts_at' => ['required', 'date', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s.v\Z,Y-m-d\TH:i:s\Z'],
            'ends_at' => ['required', 'date', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s.v\Z,Y-m-d\TH:i:s\Z', 'after:starts_at'],
        ];
    }
}
