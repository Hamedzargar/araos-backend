<?php

namespace App\Http\Requests\Production;

use Illuminate\Foundation\Http\FormRequest;

class SplitProductionBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Number of units already done; the remainder becomes a new manual batch.
            'done_quantity' => ['required', 'integer', 'min:0'],
            'production_slot_id' => ['nullable', 'integer', 'exists:production_slots,id'],
        ];
    }
}
