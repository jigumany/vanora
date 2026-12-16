<?php

namespace App\Http\Requests\Payments;

use Illuminate\Foundation\Http\FormRequest;

class FinancialEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['kind' => ['required', 'in:payment,refund_obligation,refund_paid,correction'], 'amount_minor' => ['required', 'integer', 'min:1'], 'currency' => ['required', 'size:3', 'alpha:ascii'], 'method' => ['nullable', 'in:cash,bank_transfer,external_card,other'], 'external_reference' => ['nullable', 'string', 'max:120'], 'idempotency_key' => ['required', 'string', 'max:100'], 'related_entry_id' => ['nullable', 'ulid'], 'reason' => ['required', 'string', 'max:1000'], 'notes' => ['nullable', 'string', 'max:2000'], 'occurred_at' => ['required', 'date']];
    }
}
