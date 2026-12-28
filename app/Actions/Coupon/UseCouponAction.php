<?php

namespace App\Actions\Coupon;

use App\Actions\PreInvoice\ConvertPreInvoiceIfEligibleAction;
use App\Actions\PreInvoice\RecordInvoicePaymentAction;
use App\Actions\PreInvoice\SyncLeadStageWithPaymentAction;
use App\Enums\CouponBudgetStatus;
use App\Enums\CouponStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRole;
use App\Enums\PaymentSource;
use App\Enums\PaymentStatus;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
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

        return DB::transaction(function () use ($coupon, $data, $invoice) {
            $coupon->update([
                'status' => CouponStatus::Used->value,
                'invoice_id' => $invoice->id,
                'customer_id' => $data['customer_id'] ?? $invoice->customer_id,
                'used_at' => now(),
            ]);

            (new RecordInvoicePaymentAction)->execute(
                $invoice,
                PaymentRole::Settlement,
                PaymentMethod::Coupon,
                (float) $coupon->amount,
                [
                    'source' => PaymentSource::Coupon->value,
                    'notes' => "کد تخفیف: {$coupon->code}",
                ],
                auth('admin-api')->id(),
                PaymentStatus::Paid,
                now(),
            );

            (new ConvertPreInvoiceIfEligibleAction)->execute($invoice->fresh(), auth('admin-api')->id());
            (new SyncLeadStageWithPaymentAction)->execute($invoice->fresh());

            $actor = Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('sales.coupons.manage', 'sales.coupons.view'),
                NotificationCatalog::couponUsed($coupon, $actor),
                $actor,
            );

            return $coupon->fresh(['budget', 'invoice', 'customer']);
        });
    }
}
