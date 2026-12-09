<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlatformOrganisationTransitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The controller authorizes the specific transition against its policy.
        return true;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'reason' => [
                Rule::requiredIf(in_array($this->route()?->getActionMethod(), ['requestInformation', 'reject', 'suspend', 'reactivate'], true)),
                'nullable', 'string', 'max:500',
            ],
        ];
    }
}
