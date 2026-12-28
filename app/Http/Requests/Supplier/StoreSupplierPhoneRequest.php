<?php

namespace App\Http\Requests\Supplier;

use App\Support\IranianFormats;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierPhoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['phone', 'fixed'])],
            'number' => ['required', 'string', 'regex:'.IranianFormats::PHONE],
            'extension' => ['nullable', 'string', 'regex:'.IranianFormats::EXTENSION],
            'label' => ['nullable', 'string', 'max:100'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }
}
