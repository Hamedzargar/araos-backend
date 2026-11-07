<?php

namespace App\Actions\Coupon;

use App\Enums\CouponBudgetStatus;
use App\Models\CouponBudget;
use Illuminate\Validation\ValidationException;

class CreateCouponBudgetAction
{
    public function execute(array $data, ?int $adminId = null): CouponBudget
    {
        if (CouponBudget::query()
            ->where('year', (int) $data['year'])
            ->where('quarter', (int) $data['quarter'])
            ->exists()) {
            throw ValidationException::withMessages([
                'quarter' => 'برای این سال و فصل قبلاً بودجه ثبت شده است.',
            ]);
        }

        return CouponBudget::create([
            'year' => (int) $data['year'],
            'quarter' => (int) $data['quarter'],
            'amount' => $data['amount'],
            'notes' => $data['notes'] ?? null,
            'status' => CouponBudgetStatus::Active->value,
            'created_by' => $adminId,
        ]);
    }
}
