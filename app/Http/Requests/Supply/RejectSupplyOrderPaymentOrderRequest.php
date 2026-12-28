<?php

namespace App\Http\Requests\Supply;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RejectSupplyOrderPaymentOrderRequest extends FormRequest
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
                Rule::exists('rejection_reasons', 'id')->where('context', 'payment')->whereNull('deleted_at'),
            ],
            'rejection_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
