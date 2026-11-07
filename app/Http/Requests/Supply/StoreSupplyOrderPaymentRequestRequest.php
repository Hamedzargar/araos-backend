<?php

namespace App\Http\Requests\Supply;

use Illuminate\Foundation\Http\FormRequest;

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
}
