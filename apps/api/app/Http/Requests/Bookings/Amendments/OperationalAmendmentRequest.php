<?php

namespace App\Http\Requests\Bookings\Amendments;

use Illuminate\Foundation\Http\FormRequest;

class OperationalAmendmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:8', 'max:1000'], 'contacts' => ['sometimes', 'array'], 'contacts.collection' => ['sometimes', 'array'], 'contacts.delivery' => ['sometimes', 'array'], 'contacts.collection.name' => ['sometimes', 'string', 'max:160'], 'contacts.collection.telephone' => ['sometimes', 'nullable', 'string', 'max:80'], 'contacts.collection.email' => ['sometimes', 'nullable', 'email', 'max:254'], 'contacts.collection.instructions' => ['sometimes', 'nullable', 'string', 'max:2000'], 'contacts.delivery.name' => ['sometimes', 'string', 'max:160'], 'contacts.delivery.telephone' => ['sometimes', 'nullable', 'string', 'max:80'], 'contacts.delivery.email' => ['sometimes', 'nullable', 'email', 'max:254'], 'contacts.delivery.instructions' => ['sometimes', 'nullable', 'string', 'max:2000'], 'stop_instructions' => ['sometimes', 'array'], 'stop_instructions.collection' => ['sometimes', 'nullable', 'string', 'max:2000'], 'stop_instructions.delivery' => ['sometimes', 'nullable', 'string', 'max:2000']];
    }
}
