<?php

namespace App\Http\Requests\SupplierAccounting;

use Illuminate\Foundation\Http\FormRequest;

class ApplySupplierCreditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'supply_order_id' => ['required', 'integer', 'exists:supply_orders,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
        ];
    }
}
