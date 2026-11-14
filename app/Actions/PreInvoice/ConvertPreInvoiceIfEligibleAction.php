<?php

namespace App\Actions\PreInvoice;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;

class ConvertPreInvoiceIfEligibleAction
{
    public function execute(Invoice $invoice, ?int $adminId = null): ?Invoice
    {
        if ($invoice->status !== InvoiceStatus::PreInvoice) {
            return null;
        }

        if (! $invoice->customer_approved) {
            return null;
        }

        $base = $invoice->conversionBaseAmount();

        if ($base <= 0) {
            return null;
        }

        $threshold = (float) config('pricing.invoice_conversion_threshold', 0.70);

        if (($invoice->conversionPaidAmount() / $base) < $threshold) {
            return null;
        }

        return (new TransitionInvoiceStatusAction)->execute(
            $invoice,
            InvoiceStatus::FinanceApproved,
            $adminId,
        );
    }
}
