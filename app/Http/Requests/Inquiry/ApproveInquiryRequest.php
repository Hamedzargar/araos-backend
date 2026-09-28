<?php

namespace App\Http\Requests\Inquiry;

use Illuminate\Foundation\Http\FormRequest;

class ApproveInquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `inquiry_supplier_id` is accepted as a backward-compatible alias: in the
     * variation-scoped model it is the supplier id.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('supplier_id') && $this->has('inquiry_supplier_id')) {
            $this->merge(['supplier_id' => $this->input('inquiry_supplier_id')]);
        }
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
        ];
    }
}
