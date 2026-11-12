<?php

namespace App\Http\Requests\PreInvoice;

use App\Enums\DeliveryMethod;
use App\Enums\DeliveryMode;
use App\Enums\SaleMethod;
use App\Http\Requests\PreInvoice\Concerns\ValidatesPreInvoiceSelections;
use App\Rules\JalaliDate;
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
            'coupon_codes' => ['nullable', 'array'],
            'coupon_codes.*' => ['string', 'max:100'],
            'wallet_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],

            'items.*.delivery_date' => ['nullable', new JalaliDate],
        ]);
    }
}
