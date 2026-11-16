<?php

namespace App\Http\Requests\PriceInquiry;

use Illuminate\Foundation\Http\FormRequest;

class AttachPriceInquirySupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
        ];
    }
}
