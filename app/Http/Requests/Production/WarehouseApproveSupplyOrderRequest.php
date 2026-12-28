<?php

namespace App\Http\Requests\Production;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WarehouseApproveSupplyOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['accepted', 'accepted_with_issues', 'rejected'])],
            'delivered_quantity' => ['nullable', 'integer', 'min:0'],
            'accepted_quantity' => ['nullable', 'integer', 'min:0'],
            'missing_quantity' => ['nullable', 'integer', 'min:0'],
            'damaged_quantity' => ['nullable', 'integer', 'min:0'],
            'rejection_reason_id' => [
                'nullable',
                'integer',
                Rule::exists('rejection_reasons', 'id')->where('context', 'supply_order')->whereNull('deleted_at'),
            ],
            'notes' => ['nullable', 'string'],
        ];
    }
}
