<?php

namespace App\Http\Requests\Coupon;

use Illuminate\Foundation\Http\FormRequest;

class StoreCouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:1'],
            'coupon_budget_id' => ['nullable', 'integer', 'exists:coupon_budgets,id'],
        ];
    }
}
