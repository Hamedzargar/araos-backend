<?php

namespace App\Http\Requests\Supplier;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupplierPhoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['sometimes', Rule::in(['phone', 'fixed'])],
            'number' => ['sometimes', 'string', 'regex:/^(09\d{9}|0\d{9,10})$/'],
            'extension' => ['nullable', 'string', 'regex:/^\d{1,5}$/'],
            'label' => ['nullable', 'string', 'max:100'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }
}
