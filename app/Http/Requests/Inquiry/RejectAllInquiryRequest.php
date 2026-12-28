<?php

namespace App\Http\Requests\Inquiry;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RejectAllInquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rejection_reason_id' => [
                'required',
                'integer',
                Rule::exists('rejection_reasons', 'id')->whereNull('deleted_at'),
            ],
            'rejection_notes' => ['nullable', 'string'],
        ];
    }
}
