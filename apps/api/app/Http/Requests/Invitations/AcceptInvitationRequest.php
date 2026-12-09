<?php

namespace App\Http\Requests\Invitations;

use Illuminate\Foundation\Http\FormRequest;

class AcceptInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['invitation_id' => ['required', 'string', 'ulid'], 'token' => ['required', 'string', 'min:40', 'max:100']];
    }
}
