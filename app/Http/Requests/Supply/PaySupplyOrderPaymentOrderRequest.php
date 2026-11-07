<?php

namespace App\Http\Requests\Supply;

use App\Rules\JalaliDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PaySupplyOrderPaymentOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'method' => ['nullable', Rule::in(['cash', 'bank_transfer', 'check'])],
            'payment_date' => ['nullable', new JalaliDate],
            'reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'receipt_media_id' => ['nullable', 'integer', 'exists:media,id'],
            'cheque_media_id' => ['nullable', 'integer', 'exists:media,id'],
        ];
    }
}
