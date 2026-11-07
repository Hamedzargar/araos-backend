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
            // Omit delivered_quantity to deliver the full ordered quantity.
            'delivered_quantity' => ['nullable', 'integer', 'min:0'],
            'delivered_date' => ['nullable', 'string'],
            'deliverer_name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ];
    }
}
