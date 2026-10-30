<?php

namespace App\Actions\PreInvoice;

use App\Actions\Wallet\CreditCustomerWalletAction;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\RejectionReason;
use Illuminate\Support\Facades\DB;

/**
 * Cancels a pre-invoice: releases production/supplier capacity, records the
 * rejection reason, and refunds the paid amount to the customer's wallet.
 */
class CancelPreInvoiceAction
{
    public function execute(
        Invoice $invoice,
        int $rejectionReasonId,
        ?string $notes = null,
        ?int $adminId = null,
    ): Invoice {
        return DB::transaction(function () use ($invoice, $rejectionReasonId, $notes, $adminId) {
            $invoice = (new TransitionInvoiceStatusAction)->execute($invoice, InvoiceStatus::Cancelled, $adminId);

            $reason = RejectionReason::find($rejectionReasonId);

            $invoice->update([
                'rejection_reason_id' => $rejectionReasonId,
                'rejection_reason_title' => $reason?->title,
                'rejection_notes' => $notes,
            ]);

            $paid = $invoice->totalPaid();

            if ($paid > 0) {
                (new CreditCustomerWalletAction)->execute(
                    $invoice->customer_id,
                    $paid,
                    $invoice,
                    "بازگشت وجه پیش‌فاکتور {$invoice->pre_invoice_code}",
                    $adminId,
                );
            }

            return $invoice->fresh();
        });
    }
}
