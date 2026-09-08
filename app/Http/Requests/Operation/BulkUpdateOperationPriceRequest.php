<?php

namespace App\Http\Requests\Operation;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkUpdateOperationPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'operation_group_id' => ['required', 'integer', 'exists:operation_groups,id'],
            'operation_ids' => ['nullable', 'array'],
            'operation_ids.*' => ['integer', 'exists:operations,id'],
            'price' => ['required', 'numeric', 'min:0'],
            'adjustment_type' => ['required', Rule::in(['set', 'increase_percent', 'decrease_percent', 'increase_flat', 'decrease_flat'])],
        ];
    }
}
