<?php

namespace App\Http\Requests\Quotations;

use Illuminate\Foundation\Http\FormRequest;

class IssueQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['type' => ['required', 'in:estimated,fixed,manual'], 'valid_until' => ['required', 'date', 'after:now']];
    }
}
