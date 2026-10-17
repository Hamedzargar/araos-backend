<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

class RejectCustomerRequest extends FormRequest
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
        ];
    }
}
