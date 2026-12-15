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
            'account_number' => ['sometimes', 'string', 'max:255'],
            'card_number' => ['sometimes', 'string', 'max:255'],
            'sheba_number' => ['sometimes', 'string', 'max:255'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }
}
