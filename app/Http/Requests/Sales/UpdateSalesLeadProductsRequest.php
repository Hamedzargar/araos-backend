<?php

namespace App\Http\Requests\Sales;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSalesLeadProductsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'requested_products' => ['required', 'array'],
            'requested_products.*.bundle_id' => ['required', 'integer', 'exists:bundles,id'],
            'requested_products.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'requested_products.*.bundle_needed_date' => ['nullable', 'string', 'max:20'],
        ];
    }
}
