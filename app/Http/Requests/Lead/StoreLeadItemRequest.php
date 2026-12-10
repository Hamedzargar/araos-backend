<?php

namespace App\Http\Requests\Lead;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeadItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['product', 'bundle', 'custom_product', 'blueroom'])],
            'product_id' => ['required_if:type,product', 'nullable', 'integer', 'exists:products,id'],
            'bundle_id' => ['required_if:type,bundle', 'nullable', 'integer', 'exists:bundles,id'],
            'custom_name' => ['required_if:type,custom_product', 'nullable', 'string', 'max:255'],
            'custom_photo_media_id' => ['nullable', 'integer', 'exists:media,id'],
            'quantity' => ['nullable', 'numeric', 'min:1'],
        ];
    }
}
