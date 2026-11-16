<?php

namespace App\Http\Requests\PriceInquiry;

use Illuminate\Foundation\Http\FormRequest;

class SavePriceInquiryQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'price' => ['required', 'numeric', 'min:0'],
            'lead_time_days' => ['required', 'integer', 'min:0'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
