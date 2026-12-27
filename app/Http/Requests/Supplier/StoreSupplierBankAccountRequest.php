<?php

namespace App\Http\Requests\Supplier;

use Illuminate\Foundation\Http\FormRequest;

class StoreSupplierBankAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'bank_name' => ['required', 'string', 'max:255'],
            'account_holder' => ['required', 'string', 'max:255'],
            'account_number' => ['required', 'string', 'regex:/^\d{1,16}$/'],
            'card_number' => ['required', 'string', 'regex:/^\d{16}$/'],
            'sheba_number' => ['required', 'string', 'regex:/^IR\d{24}$/'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }
}
