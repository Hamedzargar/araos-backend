<?php

namespace App\Actions\Coupon;

use App\Enums\CouponBudgetStatus;
use App\Enums\CouponStatus;
use App\Models\Coupon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Validates the coupon codes entered at checkout and returns the coupons plus
 * the total discount. Nothing is persisted here; the create action marks the
 * coupons used once the invoice exists.
 */
class ResolveCouponCodesAction
{
    /**
     * @param  array<int, string>  $codes
     * @return array{coupons: Collection<int, Coupon>, discount_amount: float}
     *
     * @throws ValidationException
     */
    public function execute(array $codes): array
    {
        $coupons = collect();
        $discount = 0.0;

        foreach (array_values(array_unique($codes)) as $code) {
            $coupon = Coupon::query()
                ->with('budget')
                ->where('code', $code)
                ->where('status', CouponStatus::Unused->value)
                ->first();

            if (! $coupon) {
                throw ValidationException::withMessages([
                    'coupon_codes' => "کد تخفیف «{$code}» معتبر نیست.",
                ]);
            }

            if ($coupon->budget?->status !== CouponBudgetStatus::Active) {
                throw ValidationException::withMessages([
                    'coupon_codes' => "بودجه کد تخفیف «{$code}» فعال نیست.",
                ]);
            }

            $coupons->push($coupon);
            $discount += (float) $coupon->amount;
        }

        return [
            'coupons' => $coupons,
            'discount_amount' => round($discount, 2),
        ];
    }
}
