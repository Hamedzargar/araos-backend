<?php

namespace App\Http\Requests\Supplier;

use App\Support\IranianFormats;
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
            'account_number' => ['sometimes', 'string', 'regex:'.IranianFormats::BANK_ACCOUNT],
            'card_number' => ['sometimes', 'string', 'regex:'.IranianFormats::BANK_CARD],
            'sheba_number' => ['sometimes', 'string', 'regex:'.IranianFormats::SHEBA],
            'is_default' => ['nullable', 'boolean'],
        ];
    }
}
