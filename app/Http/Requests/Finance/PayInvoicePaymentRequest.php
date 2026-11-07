<?php

namespace App\Http\Requests\Finance;

use App\Enums\PaymentMethod;
use App\Rules\JalaliDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayInvoicePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'method' => ['nullable', Rule::in([
                PaymentMethod::Cash->value,
                PaymentMethod::BankTransfer->value,
                PaymentMethod::Check->value,
            ])],
            'payment_date' => ['nullable', new JalaliDate],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
