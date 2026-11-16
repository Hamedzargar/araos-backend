<?php

namespace App\Http\Requests\PriceInquiry;

use Illuminate\Foundation\Http\FormRequest;

class CreatePriceInquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'description' => ['required', 'string', 'max:2000'],
        ];
    }
}
