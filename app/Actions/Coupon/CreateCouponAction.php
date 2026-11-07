<?php

namespace App\Actions\Coupon;

use App\Enums\CouponBudgetStatus;
use App\Enums\CouponSeason;
use App\Enums\CouponStatus;
use App\Models\Coupon;
use App\Models\CouponBudget;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateCouponAction
{
    public function execute(array $data, ?int $adminId = null): Coupon
    {
        return DB::transaction(function () use ($data, $adminId) {
            $budget = $this->budget($data);

            if ($budget->status !== CouponBudgetStatus::Active) {
                throw ValidationException::withMessages([
                    'coupon_budget_id' => 'بودجه این فصل بسته شده است.',
                ]);
            }

            $budget = CouponBudget::query()->lockForUpdate()->findOrFail($budget->id);
            $amount = (float) $data['amount'];

            if ($budget->availableAmount() < $amount) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ درخواستی از موجودی بودجه این فصل بیشتر است.',
                ]);
            }

            if (Coupon::query()
                ->where('code', $data['code'])
                ->where('status', '!=', CouponStatus::Returned->value)
                ->exists()) {
                throw ValidationException::withMessages([
                    'code' => 'این کد کوپن قبلاً استفاده شده است.',
                ]);
            }

            return Coupon::create([
                'code' => $data['code'],
                'amount' => $amount,
                'status' => CouponStatus::Unused->value,
                'coupon_budget_id' => $budget->id,
                'created_by' => $adminId,
            ]);
        });
    }

    protected function budget(array $data): CouponBudget
    {
        if (! empty($data['coupon_budget_id'])) {
            return CouponBudget::query()->findOrFail($data['coupon_budget_id']);
        }

        $budget = CouponBudget::query()
            ->where('year', CouponSeason::currentYear())
            ->where('quarter', CouponSeason::current()->value)
            ->where('status', CouponBudgetStatus::Active->value)
            ->first();

        if (! $budget) {
            throw ValidationException::withMessages([
                'coupon_budget_id' => 'برای فصل جاری بودجه فعالی ثبت نشده است.',
            ]);
        }

        return $budget;
    }
}
