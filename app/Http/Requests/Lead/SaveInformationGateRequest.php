<?php

namespace App\Http\Requests\Lead;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveInformationGateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'information_discrepancy' => ['nullable', 'boolean'],
            'information_discrepancy_notes' => [
                'nullable', 'string', 'max:2000',
                Rule::requiredIf(fn () => $this->boolean('information_discrepancy')),
            ],
        ];
    }
}
