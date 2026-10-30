<?php

namespace App\Http\Requests\Production;

use Illuminate\Foundation\Http\FormRequest;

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
            'rejection_reason_id' => ['nullable', 'integer', 'exists:rejection_reasons,id'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
