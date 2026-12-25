<?php

namespace App\Http\Requests\InputSource;

use Illuminate\Foundation\Http\FormRequest;

class UpdateInputSourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
            'score' => ['nullable', 'integer', 'min:0', 'max:10'],
        ];
    }
}
