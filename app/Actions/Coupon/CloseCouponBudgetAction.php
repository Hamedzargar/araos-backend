<?php

namespace App\Actions\Coupon;

use App\Enums\CouponBudgetStatus;
use App\Models\CouponBudget;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

class CloseCouponBudgetAction
{
    public function execute(CouponBudget $budget): CouponBudget
    {
        $budget->update(['status' => CouponBudgetStatus::Closed->value]);

        $actor = Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission(
                'finance.coupon-budgets.manage',
                'finance.coupon-budgets.view',
                'sales.coupons.manage',
            ),
            NotificationCatalog::couponBudgetClosed($budget, $actor),
            $actor,
        );

        return $budget->fresh();
    }
}
