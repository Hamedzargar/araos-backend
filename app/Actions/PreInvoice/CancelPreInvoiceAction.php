<?php

namespace App\Actions\PreInvoice;

use App\Actions\Wallet\CreditCustomerWalletAction;
use App\Enums\CouponStatus;
use App\Enums\CreditStatus;
use App\Enums\DesignProjectStatus;
use App\Enums\InvoiceStatus;
use App\Enums\LeadStage;
use App\Models\DesignProject;
use App\Models\Invoice;
use App\Models\RejectionReason;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a pre-invoice: releases production/supplier capacity, records the
 * rejection reason, and refunds the finance-verified paid amount to the
 * customer's wallet.
 */
class CancelPreInvoiceAction
{
    public function execute(
        Invoice $invoice,
        int $rejectionReasonId,
        ?string $notes = null,
        float $cancellationPenalty = 0.0,
        ?int $adminId = null,
    ): Invoice {
        if ($invoice->hasPendingPayment()) {
            throw ValidationException::withMessages([
                'invoice' => 'تا زمانی که پرداخت در انتظار تایید مالی است، لغو امکان‌پذیر نیست.',
            ]);
        }

        return DB::transaction(function () use ($invoice, $rejectionReasonId, $notes, $cancellationPenalty, $adminId) {
            $invoice = (new TransitionInvoiceStatusAction)->execute($invoice, InvoiceStatus::Cancelled, $adminId);

            $reason = RejectionReason::find($rejectionReasonId);

            $invoice->update([
                'rejection_reason_id' => $rejectionReasonId,
                'rejection_reason_title' => $reason?->title,
                'rejection_notes' => $notes,
            ]);

            $invoice->credits()
                ->whereNotIn('status', [CreditStatus::Cancelled->value, CreditStatus::Rejected->value])
                ->update([
                    'status' => CreditStatus::Cancelled->value,
                    'cancelled_at' => now(),
                ]);

            foreach ($invoice->coupons()->where('status', CouponStatus::Used->value)->get() as $coupon) {
                $coupon->update([
                    'status' => CouponStatus::Unused->value,
                    'invoice_id' => null,
                    'customer_id' => null,
                    'used_at' => null,
                ]);
            }

            DesignProject::query()
                ->whereHas('invoiceItem', fn ($query) => $query->where('invoice_id', $invoice->id))
                ->update(['status' => DesignProjectStatus::Cancelled->value]);

            $invoice->lead?->update([
                'stage' => LeadStage::Cancelled->value,
                'entered_stage_at' => now(),
            ]);

            $refund = max(0, $invoice->refundablePaidAmount() - max(0, $cancellationPenalty));

            if ($refund > 0) {
                (new CreditCustomerWalletAction)->execute(
                    $invoice->customer_id,
                    $refund,
                    $invoice,
                    "بازگشت وجه پیش‌فاکتور {$invoice->pre_invoice_code}",
                    $adminId,
                );
            }

            return $invoice->fresh();
        });
    }
}
