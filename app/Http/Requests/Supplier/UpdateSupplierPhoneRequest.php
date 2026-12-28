<?php

namespace App\Http\Requests\Supplier;

use App\Support\IranianFormats;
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
            'number' => ['sometimes', 'string', 'regex:'.IranianFormats::PHONE],
            'extension' => ['nullable', 'string', 'regex:'.IranianFormats::EXTENSION],
            'label' => ['nullable', 'string', 'max:100'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }
}
