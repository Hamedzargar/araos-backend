<?php

namespace App\Http\Requests\PreInvoice;

use App\Enums\DeliveryMethod;
use App\Enums\DeliveryMode;
use App\Http\Requests\PreInvoice\Concerns\ValidatesPreInvoiceSelections;
use App\Models\Lead;
use App\Rules\JalaliDate;
use App\Support\IranianFormats;
use App\Support\SaleMethods;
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
        $lead = Lead::where('lead_code', $this->input('pre_invoice_code'))->first();
        $customer = $lead?->customer;
        $defaultAddress = $customer?->addresses()->where('is_default', true)->first();

        return array_merge($this->cartItemRules(), $this->selectionRules(), [
            'pre_invoice_code' => ['required', 'string', 'exists:leads,lead_code'],

            'legal_name' => [
                'nullable', 'string', 'max:255',
                Rule::requiredIf(fn () => blank($customer?->legal_name)),
            ],
            'national_id' => [
                'nullable', 'string', 'regex:'.IranianFormats::NATIONAL_ID,
                Rule::requiredIf(fn () => blank($customer?->national_id)),
            ],
            'economic_code' => [
                'nullable', 'string', 'regex:'.IranianFormats::ECONOMIC_CODE,
                Rule::requiredIf(fn () => blank($customer?->economic_code)),
            ],
            'postal_code' => [
                'nullable', 'string', 'regex:'.IranianFormats::POSTAL_CODE,
                Rule::requiredIf(fn () => blank($defaultAddress?->postal_code)),
            ],

            'delivery_method' => ['required', Rule::enum(DeliveryMethod::class)],
            'delivery_address_id' => ['nullable', 'required_if:delivery_method,ship_to_address', 'integer', 'exists:customer_addresses,id'],
            'delivery_mode' => ['required', Rule::enum(DeliveryMode::class)],

            'sale_method' => ['required', Rule::in(SaleMethods::keys())],
            'coupon_codes' => ['nullable', 'array'],
            'coupon_codes.*' => ['string', 'max:100'],
            'wallet_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],

            'items.*.delivery_date' => ['nullable', new JalaliDate],
        ]);
    }
}
