<?php

namespace App\Http\Requests\Supply;

use App\Models\SupplyOrderRequest;
use App\Support\SupplyOrderAmountGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateSupplyOrderPaymentRequestReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'receipt_media_id' => ['required', 'integer', 'exists:media,id'],
            'document_amount' => ['required', 'numeric', 'min:1'],
            'requested_amount' => ['nullable', 'numeric', 'min:0'],
            'supplier_bank_account_id' => ['nullable', 'integer', 'exists:supplier_bank_accounts,id'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'bank_account_holder' => ['nullable', 'string', 'max:255'],
            'bank_account_number' => ['nullable', 'string', 'regex:/^\d{1,16}$/'],
            'bank_card_number' => ['nullable', 'string', 'regex:/^\d{16}$/'],
            'bank_sheba_number' => ['nullable', 'string', 'regex:/^IR\d{24}$/'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $request = $this->route('supplyOrderRequest');

                if (! $request instanceof SupplyOrderRequest) {
                    return;
                }

                $document = $this->input('document_amount') !== null
                    ? (float) $this->input('document_amount')
                    : ($request->document_amount !== null ? (float) $request->document_amount : null);

                $requested = $this->input('requested_amount') !== null
                    ? (float) $this->input('requested_amount')
                    : ($request->requested_amount !== null ? (float) $request->requested_amount : null);

                SupplyOrderAmountGuard::validateRequestedWithinDocument(
                    $validator,
                    $document,
                    $requested,
                );
            },
        ];
    }
}
