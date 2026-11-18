<?php

namespace App\Http\Requests\Production;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupplyOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Settlement & credit (تسویه و اعتبار)
            'settlement_method' => ['nullable', Rule::in(['cash', 'credit'])],
            'invoice_type' => ['nullable', Rule::in(['official', 'unofficial'])],
            'net_total' => ['nullable', 'numeric', 'min:0'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'final_amount' => ['nullable', 'numeric', 'min:0'],
            'document_amount' => ['nullable', 'numeric', 'min:0'],
            'requested_amount' => ['nullable', 'numeric', 'min:0'],

            // Payment execution
            'payment_execution' => ['nullable', Rule::in(['bank_transfer', 'check'])],
            'bank_account' => ['nullable', 'string', 'max:255'],
            'check_beneficiary' => ['nullable', 'string', 'max:255'],
            'check_national_id' => ['nullable', 'string', 'max:255'],
            'check_due_date' => ['nullable', 'string'],
            'check_description' => ['nullable', 'string'],

            // Purchase invoice
            'invoice_media_id' => ['nullable', 'integer', 'exists:media,id'],
        ];
    }
}
