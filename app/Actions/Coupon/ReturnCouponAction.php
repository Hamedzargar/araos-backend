<?php

namespace App\Actions\Coupon;

use App\Enums\CouponStatus;
use App\Models\Coupon;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

class ReturnCouponAction
{
    public function execute(Coupon $coupon): Coupon
    {
        if ($coupon->status === CouponStatus::Returned) {
            return $coupon->fresh();
        }

        $coupon->update([
            'status' => CouponStatus::Returned->value,
            'returned_at' => now(),
        ]);

        $actor = Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission('sales.coupons.manage', 'sales.coupons.view'),
            NotificationCatalog::couponReturned($coupon, $actor),
            $actor,
        );

        return $coupon->fresh(['budget', 'invoice', 'customer']);
    }
}
