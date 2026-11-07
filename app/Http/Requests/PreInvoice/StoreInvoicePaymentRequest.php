<?php

namespace App\Http\Requests\PreInvoice;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRole;
use App\Rules\JalaliDate;
use App\Support\BankAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInvoicePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1'],
            'method' => ['required', Rule::in([PaymentMethod::Cash->value, PaymentMethod::BankTransfer->value, PaymentMethod::Check->value])],
            'role' => ['nullable', Rule::enum(PaymentRole::class)],
            'due_date' => ['nullable', new JalaliDate],
            'payment_date' => ['nullable', new JalaliDate],
            'check_number' => ['nullable', 'string', 'max:50'],
            'check_due_date' => ['nullable', new JalaliDate],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'bank_account_id' => ['nullable', 'string', Rule::in(BankAccount::ids())],
            'transfer_reference' => ['nullable', 'string', 'max:255'],
            'receipt_media_id' => ['required', 'integer', 'exists:media,id'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
