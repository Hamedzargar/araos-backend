<?php

namespace App\Actions\Coupon;

use App\Enums\CouponStatus;
use App\Models\Coupon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateCouponAction
{
    public function execute(Coupon $coupon, array $data): Coupon
    {
        if ($coupon->status !== CouponStatus::Unused) {
            throw ValidationException::withMessages([
                'coupon' => 'فقط کوپن استفاده‌نشده قابل ویرایش است.',
            ]);
        }

        return DB::transaction(function () use ($coupon, $data) {
            $amount = isset($data['amount']) ? (float) $data['amount'] : (float) $coupon->amount;

            $budget = $coupon->budget()->lockForUpdate()->first();

            if ($budget->availableAmount() + (float) $coupon->amount < $amount) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ جدید از موجودی بودجه این فصل بیشتر است.',
                ]);
            }

            $coupon->update([
                'amount' => $amount,
            ]);

            return $coupon->fresh(['budget', 'invoice', 'customer']);
        });
    }
}
