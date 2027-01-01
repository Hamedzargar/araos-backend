<?php

namespace App\Http\Requests\Lead;

use Illuminate\Foundation\Http\FormRequest;

class ReviveLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'contact_result' => ['nullable', 'string'],
            'new_sla' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
