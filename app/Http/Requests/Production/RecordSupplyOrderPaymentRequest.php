<?php

namespace App\Http\Requests\Production;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordSupplyOrderPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['nullable', Rule::in(['cash', 'bank_transfer', 'check'])],
            'paid_at' => ['nullable', 'string'],
            'reference' => ['nullable', 'string', 'max:255'],
            'bank_snapshot' => ['nullable', 'array'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
