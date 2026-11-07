<?php

namespace App\Actions\Coupon;

use App\Enums\CouponBudgetStatus;
use App\Models\CouponBudget;

class CloseCouponBudgetAction
{
    public function execute(CouponBudget $budget): CouponBudget
    {
        $budget->update(['status' => CouponBudgetStatus::Closed->value]);

        return $budget->fresh();
    }
}
