<?php

namespace App\Http\Requests\Bundle;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOperationBundleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'assemble_time' => ['nullable', 'integer', 'min:0'],
            'extra_fees' => ['nullable', 'numeric', 'min:0'],
            'operation_description' => ['nullable', 'string'],
        ];
    }
}
