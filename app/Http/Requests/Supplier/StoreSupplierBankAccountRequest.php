<?php

namespace App\Http\Requests\Supplier;

use App\Support\IranianFormats;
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
            'account_number' => ['required', 'string', 'regex:'.IranianFormats::BANK_ACCOUNT],
            'card_number' => ['required', 'string', 'regex:'.IranianFormats::BANK_CARD],
            'sheba_number' => ['required', 'string', 'regex:'.IranianFormats::SHEBA],
            'is_default' => ['nullable', 'boolean'],
        ];
    }
}
