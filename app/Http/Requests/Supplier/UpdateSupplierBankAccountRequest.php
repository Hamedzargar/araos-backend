<?php

namespace App\Http\Requests\Supplier;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSupplierBankAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'bank_name' => ['sometimes', 'string', 'max:255'],
            'account_holder' => ['sometimes', 'string', 'max:255'],
            'account_number' => ['sometimes', 'string', 'regex:/^\d{1,16}$/'],
            'card_number' => ['sometimes', 'string', 'regex:/^\d{16}$/'],
            'sheba_number' => ['sometimes', 'string', 'regex:/^IR\d{24}$/'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }
}
