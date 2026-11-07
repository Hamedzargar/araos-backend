<?php

namespace App\Http\Requests\Production;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideSupplyOrderIssueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['split', 'resource'])],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'expected_date' => ['nullable', 'string'],
        ];
    }
}
