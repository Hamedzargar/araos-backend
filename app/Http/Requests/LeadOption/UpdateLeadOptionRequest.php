<?php

namespace App\Http\Requests\LeadOption;

use Illuminate\Foundation\Http\FormRequest;

class UpdateLeadOptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'score' => ['nullable', 'integer', 'min:0', 'max:10'],
        ];
    }
}
