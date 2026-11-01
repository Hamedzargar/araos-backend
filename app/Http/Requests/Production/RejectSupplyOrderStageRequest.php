<?php

namespace App\Http\Requests\Production;

use Illuminate\Foundation\Http\FormRequest;

class RejectSupplyOrderStageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rejection_reason_id' => ['required', 'integer', 'exists:rejection_reasons,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
