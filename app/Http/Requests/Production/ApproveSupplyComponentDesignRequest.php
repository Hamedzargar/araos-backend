<?php

namespace App\Http\Requests\Production;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApproveSupplyComponentDesignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'approved' => ['required', 'boolean'],
            'rejection_reason_id' => [
                'nullable',
                'integer',
                Rule::exists('rejection_reasons', 'id')->whereNull('deleted_at'),
            ],
            'notes' => ['nullable', 'string'],
        ];
    }
}
