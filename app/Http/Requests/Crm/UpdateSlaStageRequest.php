<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSlaStageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'deadline_hours' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'warning_percent' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
