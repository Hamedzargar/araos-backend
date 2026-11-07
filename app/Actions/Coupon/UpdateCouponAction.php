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
            $code = $data['code'] ?? $coupon->code;
            $amount = isset($data['amount']) ? (float) $data['amount'] : (float) $coupon->amount;

            if (Coupon::query()
                ->where('code', $code)
                ->where('id', '!=', $coupon->id)
                ->where('status', '!=', CouponStatus::Returned->value)
                ->exists()) {
                throw ValidationException::withMessages([
                    'code' => 'این کد کوپن قبلاً استفاده شده است.',
                ]);
            }

            $budget = $coupon->budget()->lockForUpdate()->first();

            if ($budget->availableAmount() + (float) $coupon->amount < $amount) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ جدید از موجودی بودجه این فصل بیشتر است.',
                ]);
            }

            $coupon->update([
                'code' => $code,
                'amount' => $amount,
            ]);

            return $coupon->fresh(['budget', 'invoice', 'customer']);
        });
    }
}
