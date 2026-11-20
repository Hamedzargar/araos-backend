<?php

namespace App\Http\Requests\Production;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOperationDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'supply_decision' => ['required', Rule::in(['same', 'new'])],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'suppliers' => ['nullable', 'array'],
            'suppliers.*.component_id' => ['required_with:suppliers', 'integer', 'exists:invoice_item_components,id'],
            'suppliers.*.supplier_id' => ['required_with:suppliers', 'integer', 'exists:suppliers,id'],
            'suppliers.*.quantity' => ['nullable', 'integer', 'min:1'],
            'production_slot_id' => ['nullable', 'integer', 'exists:production_slots,id'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
