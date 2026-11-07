<?php

namespace App\Actions\Coupon;

use App\Enums\CouponStatus;
use App\Models\Coupon;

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

        return $coupon->fresh(['budget', 'invoice', 'customer']);
    }
}
