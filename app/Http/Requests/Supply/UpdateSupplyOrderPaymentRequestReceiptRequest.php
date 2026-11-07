<?php

namespace App\Http\Requests\Supply;

use Illuminate\Foundation\Http\FormRequest;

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
        ];
    }
}
