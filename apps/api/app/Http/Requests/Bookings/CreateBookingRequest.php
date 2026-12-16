<?php

namespace App\Http\Requests\Bookings;

use Illuminate\Foundation\Http\FormRequest;

class CreateBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return ['contacts' => ['sometimes', 'array'], 'contacts.collection' => ['sometimes', 'array'], 'contacts.delivery' => ['sometimes', 'array'],
            'contacts.collection.name' => ['required_with:contacts.collection', 'string', 'max:160'], 'contacts.collection.telephone' => ['nullable', 'string', 'max:80'], 'contacts.collection.email' => ['nullable', 'email', 'max:254'], 'contacts.collection.instructions' => ['nullable', 'string', 'max:2000'],
            'contacts.delivery.name' => ['required_with:contacts.delivery', 'string', 'max:160'], 'contacts.delivery.telephone' => ['nullable', 'string', 'max:80'], 'contacts.delivery.email' => ['nullable', 'email', 'max:254'], 'contacts.delivery.instructions' => ['nullable', 'string', 'max:2000']];
    }
}
