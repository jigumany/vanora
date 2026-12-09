<?php

namespace App\Http\Requests\Organisations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMembershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['role' => ['required', 'string', Rule::exists('access_roles', 'key')->where('scope', 'organisation')]];
    }
}
