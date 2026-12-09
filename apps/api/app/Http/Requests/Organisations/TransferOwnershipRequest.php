<?php

namespace App\Http\Requests\Organisations;

use Illuminate\Foundation\Http\FormRequest;

class TransferOwnershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['membership_id' => ['required', 'string', 'ulid']];
    }
}
