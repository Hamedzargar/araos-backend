<?php

namespace App\Actions\PreInvoice;

use App\Actions\Crm\ResetLeadAssignmentSlaAction;
use App\Actions\Wallet\CreditCustomerWalletAction;
use App\Enums\CouponStatus;
use App\Enums\CreditStatus;
use App\Enums\DesignProjectStatus;
use App\Enums\InvoiceStatus;
use App\Enums\LeadStage;
use App\Enums\PaymentStatus;
use App\Models\Admin;
use App\Models\DesignProject;
use App\Models\Invoice;
use App\Models\RejectionReason;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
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

        $wasPreInvoice = $invoice->status === InvoiceStatus::PreInvoice;

        return DB::transaction(function () use ($invoice, $rejectionReasonId, $notes, $cancellationPenalty, $adminId, $wasPreInvoice) {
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

            // A credit payment is dead once the invoice is cancelled: it must not
            // stay `paid` (it is already excluded from refunds/conversion).
            $invoice->payments()
                ->whereNotNull('credit_id')
                ->whereNotIn('status', [PaymentStatus::Cancelled->value, PaymentStatus::Rejected->value])
                ->update(['status' => PaymentStatus::Cancelled->value]);

            // Used coupons are cancelled (unusable) and their budget is recharged
            // (a cancelled coupon no longer counts as reserved/consumed).
            foreach ($invoice->coupons()->where('status', CouponStatus::Used->value)->get() as $coupon) {
                $coupon->update([
                    'status' => CouponStatus::Cancelled->value,
                    'returned_at' => now(),
                ]);
            }

            DesignProject::query()
                ->whereHas('invoiceItem', fn ($query) => $query->where('invoice_id', $invoice->id))
                ->update(['status' => DesignProjectStatus::Cancelled->value]);

            // A pre-invoice cancelled before conversion frees the lead's
            // one-time code so it can be used again. A converted invoice keeps
            // the lead cancelled.
            if ($wasPreInvoice) {
                $invoice->lead?->update([
                    'stage' => LeadStage::Funnel3->value,
                    'entered_stage_at' => now(),
                    'pre_invoice_created_at' => null,
                ]);

                if ($lead = $invoice->lead?->fresh()) {
                    (new ResetLeadAssignmentSlaAction)->execute($lead, LeadStage::Funnel3);
                }
            } else {
                $invoice->lead?->update([
                    'stage' => LeadStage::Cancelled->value,
                    'entered_stage_at' => now(),
                ]);

                if ($lead = $invoice->lead?->fresh()) {
                    (new ResetLeadAssignmentSlaAction)->execute($lead, LeadStage::Cancelled);
                }
            }

            $refund = max(0, $invoice->refundablePaidAmount() - max(0, $cancellationPenalty));

            if ($refund > 0) {
                (new CreditCustomerWalletAction)->execute(
                    $invoice->customer_id,
                    $refund,
                    $invoice,
                    "?????? ??? ?????????? {$invoice->pre_invoice_code}",
                    $adminId,
                );

                $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

                Notifier::toAdmins(
                    Notifier::withPermission(
                        'finance.pre-invoices.manage',
                        'finance.payments.manage',
                        'sales.pre-invoices.manage',
                    ),
                    NotificationCatalog::walletRefunded($invoice, $refund, $actor),
                    $actor,
                );
            }

            return $invoice->fresh();
        });
    }
}
