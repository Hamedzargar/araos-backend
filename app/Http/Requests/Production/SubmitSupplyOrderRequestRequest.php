<?php

namespace App\Http\Requests\Production;

use Illuminate\Foundation\Http\FormRequest;

class SubmitSupplyOrderRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'invoice_media_id' => ['nullable', 'integer', 'exists:media,id'],
            'document_amount' => ['nullable', 'numeric', 'min:0'],
            'requested_amount' => ['nullable', 'numeric', 'min:0'],
            'supplier_bank_account_id' => ['nullable', 'integer', 'exists:supplier_bank_accounts,id'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'bank_account_holder' => ['nullable', 'string', 'max:255'],
            'bank_account_number' => ['nullable', 'string', 'regex:/^\d{1,16}$/'],
            'bank_card_number' => ['nullable', 'string', 'regex:/^\d{16}$/'],
            'bank_sheba_number' => ['nullable', 'string', 'regex:/^IR\d{24}$/'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
