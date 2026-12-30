<?php

namespace App\Http\Requests\Production;

use App\Models\SupplyOrder;
use App\Support\IranianFormats;
use App\Support\SupplyOrderAmountGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateSupplyOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Settlement & credit (تسویه و اعتبار).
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
            'check_national_id' => ['nullable', 'string', 'regex:'.IranianFormats::NATIONAL_ID_OR_CODE],
            'check_due_date' => ['nullable', 'string'],
            'check_description' => ['nullable', 'string'],

            // Purchase invoice
            'invoice_media_id' => ['nullable', 'integer', 'exists:media,id'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $order = $this->route('supplyOrder');

                if (! $order instanceof SupplyOrder) {
                    return;
                }

                $document = $this->has('document_amount')
                    ? ($this->input('document_amount') !== null ? (float) $this->input('document_amount') : null)
                    : ($order->documentAmount() !== null ? (float) $order->documentAmount() : null);

                $requested = $this->has('requested_amount')
                    ? ($this->input('requested_amount') !== null ? (float) $this->input('requested_amount') : null)
                    : ($order->requestedAmount() !== null ? (float) $order->requestedAmount() : null);

                SupplyOrderAmountGuard::validateRequestedWithinDocument(
                    $validator,
                    $document,
                    $requested,
                );
            },
        ];
    }
}
