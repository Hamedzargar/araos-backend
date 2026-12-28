<?php

namespace App\Http\Requests\RejectionReason;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRejectionReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // `context` is immutable after creation and intentionally not accepted here.
            'title' => ['sometimes', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
