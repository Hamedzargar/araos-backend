<?php

namespace App\Http\Requests\Inquiry;

use Illuminate\Foundation\Http\FormRequest;

class ApproveInquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'inquiry_supplier_id' => ['required', 'integer', 'exists:inquiry_suppliers,id'],
        ];
    }
}
