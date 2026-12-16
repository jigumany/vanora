<?php

namespace App\Http\Requests\Dispatch;

use Illuminate\Foundation\Http\FormRequest;

class ReportOperationalExceptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return ['category' => ['required', 'in:vehicle_breakdown,driver_unavailable,access_issue,customer_unavailable,failed_collection,failed_delivery,damage,delay,other'], 'severity' => ['required', 'in:low,normal,high,critical'], 'description' => ['required', 'string', 'min:8', 'max:4000']];
    }
}
