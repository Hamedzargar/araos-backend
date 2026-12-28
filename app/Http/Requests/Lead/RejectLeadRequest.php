<?php

namespace App\Http\Requests\Lead;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RejectLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rejection_reason_id' => ['required', 'integer', 'exists:rejection_reasons,id'],
            'rejection_notes' => ['nullable', 'string'],
            'destination' => ['nullable', Rule::in(['cold_pool', 'death_pool'])],
        ];
    }
}
