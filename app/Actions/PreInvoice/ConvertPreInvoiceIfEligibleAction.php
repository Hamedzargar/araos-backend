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

        if (! $invoice->hasReachedConversionThreshold()) {
            return null;
        }

        return (new TransitionInvoiceStatusAction)->execute(
            $invoice,
            InvoiceStatus::FinanceApproved,
            $adminId,
        );
    }
}
