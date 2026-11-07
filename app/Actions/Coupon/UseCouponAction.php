<?php

namespace App\Actions\Coupon;

use App\Enums\CouponBudgetStatus;
use App\Enums\CouponStatus;
use App\Models\Coupon;
use App\Models\Invoice;
use Illuminate\Validation\ValidationException;

class UseCouponAction
{
    public function execute(Coupon $coupon, array $data): Coupon
    {
        if ($coupon->status !== CouponStatus::Unused) {
            throw ValidationException::withMessages([
                'coupon' => 'این کوپن قابل استفاده نیست.',
            ]);
        }

        if ($coupon->budget?->status !== CouponBudgetStatus::Active) {
            throw ValidationException::withMessages([
                'coupon' => 'بودجه این کوپن بسته شده است.',
            ]);
        }

        $invoice = Invoice::query()->findOrFail($data['invoice_id']);

        $coupon->update([
            'status' => CouponStatus::Used->value,
            'invoice_id' => $invoice->id,
            'customer_id' => $data['customer_id'] ?? $invoice->customer_id,
            'used_at' => now(),
        ]);

        return $coupon->fresh(['budget', 'invoice', 'customer']);
    }
}
