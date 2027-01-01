<?php

namespace App\Http\Requests\Finance;

use Illuminate\Foundation\Http\FormRequest;

class ApproveInvoiceCancellationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'cancellation_penalty' => ['required', 'numeric', 'min:0'],
            'cancellation_notes' => ['sometimes', 'required', 'string', 'max:2000'],
        ];
    }
}
