<?php

namespace App\Actions\PreInvoice;

use App\Enums\InvoiceStatus;
use App\Enums\ProductionBatchStatus;
use App\Models\Invoice;
use App\Models\ProductionBatch;

/**
 * Recomputes an invoice's operations stage from the underlying state and
 * advances the status when the conditions are met. Called by the actions that
 * change that state (supply delivered, production completed) so the status is
 * stored, never derived on read.
 *
 *   supply (+ supply_done + design_done) → production
 *   production (+ all batches completed) → ready_for_delivery
 */
class SyncInvoiceStageAction
{
    public function execute(Invoice $invoice): Invoice
    {
        $invoice = $invoice->fresh();

        if ($invoice->status === InvoiceStatus::Supply
            && $invoice->supply_done
            && $invoice->design_done) {
            $invoice = (new TransitionInvoiceStatusAction)->execute($invoice, InvoiceStatus::Production);
        }

        if ($invoice->status === InvoiceStatus::Production && $this->allBatchesCompleted($invoice)) {
            $invoice = (new TransitionInvoiceStatusAction)->execute($invoice, InvoiceStatus::ReadyForDelivery);
        }

        return $invoice;
    }

    protected function allBatchesCompleted(Invoice $invoice): bool
    {
        $batches = ProductionBatch::query()
            ->whereHas('invoiceItem', fn ($q) => $q->where('invoice_id', $invoice->id));

        return $batches->exists()
            && ! (clone $batches)->where('status', '!=', ProductionBatchStatus::Completed->value)->exists();
    }
}
