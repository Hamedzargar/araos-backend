<?php

namespace App\Http\Requests\Coupon;

use App\Enums\CouponSeason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCouponBudgetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'min:1300', 'max:1500'],
            'quarter' => ['required', Rule::enum(CouponSeason::class)],
            'amount' => ['required', 'numeric', 'min:1'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
