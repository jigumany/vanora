<?php

namespace App\Http\Requests\Dispatch;

use Illuminate\Foundation\Http\FormRequest;

class DriverMilestoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return ['action' => ['required', 'in:start,collection_confirm,transit,delivery_confirm,complete'], 'recipient_name' => ['nullable', 'string', 'max:160'], 'confirmation_method' => ['nullable', 'in:recipient_name,one_time_code,signature,photo'], 'notes' => ['nullable', 'string', 'max:2000']];
    }
}
