<?php

namespace App\Http\Requests\Supply;

use App\Support\SupplyOrderAmountGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreSupplyOrderPaymentRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'receipt_media_id' => ['nullable', 'integer', 'exists:media,id'],
            'document_amount' => ['nullable', 'numeric', 'min:1'],
            'requested_amount' => ['required', 'numeric', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                SupplyOrderAmountGuard::validateRequestedWithinDocument(
                    $validator,
                    $this->input('document_amount') !== null ? (float) $this->input('document_amount') : null,
                    $this->input('requested_amount') !== null ? (float) $this->input('requested_amount') : null,
                );
            },
        ];
    }
}
