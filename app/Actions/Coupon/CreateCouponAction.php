<?php

namespace App\Actions\Coupon;

use App\Enums\CouponBudgetStatus;
use App\Enums\CouponSeason;
use App\Enums\CouponStatus;
use App\Models\Admin;
use App\Models\Coupon;
use App\Models\CouponBudget;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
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

            $coupon = Coupon::create([
                'code' => $this->generateCode(),
                'amount' => $amount,
                'status' => CouponStatus::Unused->value,
                'coupon_budget_id' => $budget->id,
                'created_by' => $adminId,
            ]);

            $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('sales.coupons.manage', 'sales.coupons.view'),
                NotificationCatalog::couponChanged($coupon, 'created', $actor),
                $actor,
            );

            return $coupon;
        });
    }

    protected function generateCode(): string
    {
        do {
            $prefix = chr(random_int(97, 122)).chr(random_int(97, 122));
            $code = $prefix.'-'.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        } while (Coupon::query()->where('code', $code)->exists());

        return $code;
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
