<?php

namespace App\Http\Requests\PreInvoice;

use App\Enums\DeliveryMethod;
use App\Enums\DeliveryMode;
use App\Enums\PaymentMethod;
use App\Enums\PaymentMode;
use App\Enums\SaleMethod;
use App\Http\Requests\PreInvoice\Concerns\ValidatesPreInvoiceSelections;
use App\Rules\JalaliDate;
use App\Support\BankAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePreInvoiceRequest extends FormRequest
{
    use ValidatesPreInvoiceSelections;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return array_merge($this->cartItemRules(), $this->selectionRules(), [
            'pre_invoice_code' => ['required', 'string', 'exists:leads,pre_invoice_code'],

            'delivery_method' => ['required', Rule::enum(DeliveryMethod::class)],
            'delivery_address_id' => ['nullable', 'required_if:delivery_method,ship_to_address', 'integer', 'exists:customer_addresses,id'],
            'delivery_mode' => ['required', Rule::enum(DeliveryMode::class)],

            'sale_method' => ['required', Rule::enum(SaleMethod::class)],
            'payment_mode' => ['required', Rule::enum(PaymentMode::class)],
            'notes' => ['nullable', 'string'],

            'items.*.delivery_date' => ['nullable', new JalaliDate],

            'payments' => ['required', 'array', 'size:1'],
            'payments.*.method' => ['required', Rule::in([PaymentMethod::Cash->value, PaymentMethod::BankTransfer->value, PaymentMethod::Check->value])],
            'payments.*.amount' => ['nullable', 'numeric', 'min:1', 'required_if:payment_mode,advance'],
            'payments.*.due_date' => ['nullable', new JalaliDate],
            'payments.*.payment_date' => ['nullable', new JalaliDate],
            'payments.*.check_number' => ['nullable', 'string', 'max:50'],
            'payments.*.check_due_date' => ['nullable', new JalaliDate],
            'payments.*.bank_name' => ['nullable', 'string', 'max:255'],
            'payments.*.bank_account_id' => ['nullable', 'string', Rule::in(BankAccount::ids())],
            'payments.*.transfer_reference' => ['nullable', 'string', 'max:255'],
            'payments.*.receipt_media_id' => ['required', 'integer', 'exists:media,id'],
            'payments.*.notes' => ['nullable', 'string'],
        ]);
    }
}
