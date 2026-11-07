<?php

namespace App\Http\Requests\Supply;

use App\Rules\JalaliDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateSupplyOrderPaymentOrdersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'orders' => ['required', 'array', 'min:1'],
            'orders.*.amount' => ['required', 'numeric', 'min:0.01'],
            'orders.*.due_date' => ['nullable', new JalaliDate],
            'orders.*.method' => ['nullable', Rule::in(['cash', 'bank_transfer', 'check'])],
            'orders.*.reference' => ['nullable', 'string', 'max:255'],
            'orders.*.bank_snapshot' => ['nullable', 'array'],
            'orders.*.notes' => ['nullable', 'string'],
            'orders.*.mismatch_type' => ['nullable', 'string', 'max:50'],
            'orders.*.mismatch_acknowledged' => ['nullable', 'boolean'],
        ];
    }
}
