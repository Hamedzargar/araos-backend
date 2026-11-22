<?php

namespace App\Http\Requests\Supply;

use App\Models\SupplyOrder;
use App\Support\SupplyOrderAmountGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateDelayedSupplyOrderReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'receipt_media_id' => ['required', 'integer', 'exists:media,id'],
            'document_amount' => ['required', 'numeric', 'min:0'],
            'requested_amount' => ['nullable', 'numeric', 'min:0'],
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

                $document = $this->input('document_amount') !== null
                    ? (float) $this->input('document_amount')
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
