<?php

namespace App\Http\Requests\Production;

use App\Support\IranianFormats;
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
            'bank_account_number' => ['nullable', 'string', 'regex:'.IranianFormats::BANK_ACCOUNT],
            'bank_card_number' => ['nullable', 'string', 'regex:'.IranianFormats::BANK_CARD],
            'bank_sheba_number' => ['nullable', 'string', 'regex:'.IranianFormats::SHEBA],
            'notes' => ['nullable', 'string'],
        ];
    }
}
