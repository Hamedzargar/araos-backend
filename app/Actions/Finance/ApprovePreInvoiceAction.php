<?php

namespace App\Actions\Finance;

use App\Actions\PreInvoice\TransitionInvoiceStatusAction;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use Illuminate\Validation\ValidationException;

/**
 * Finance approves a pre-invoice as a whole. Used when there is no pending
 * payment to approve (e.g. cash-only orders, which are paid on creation).
 * Converts the pre-invoice to `finance_approved` (which commits production).
 */
class ApprovePreInvoiceAction
{
    public function execute(Invoice $invoice, ?int $adminId = null): Invoice
    {
        if ($invoice->status !== InvoiceStatus::PreInvoice) {
            throw ValidationException::withMessages([
                'invoice' => 'فقط پیش‌فاکتور قابل تایید است.',
            ]);
        }

        if (! $invoice->customer_approved) {
            throw ValidationException::withMessages([
                'invoice' => 'تایید مشتری ثبت نشده است.',
            ]);
        }

        $base = $invoice->conversionBaseAmount();
        $threshold = (float) config('pricing.invoice_conversion_threshold', 0.70);

        if ($base <= 0 || ($invoice->conversionPaidAmount() / $base) < $threshold) {
            throw ValidationException::withMessages([
                'invoice' => 'مبلغ پرداخت‌شده به حد نصاب نرسیده است.',
            ]);
        }

        return (new TransitionInvoiceStatusAction)->execute($invoice, InvoiceStatus::FinanceApproved, $adminId);
    }
}
