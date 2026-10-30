<?php

namespace App\Http\Requests\Production;

use Illuminate\Foundation\Http\FormRequest;

class DeliverSupplyOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Optional: omit to mark everything delivered. Provide per-item
            // quantities for a partial delivery.
            'items' => ['nullable', 'array'],
            'items.*.id' => ['required', 'integer', 'exists:invoice_item_components,id'],
            'items.*.delivered_quantity' => ['required', 'integer', 'min:0'],
        ];
    }
}
