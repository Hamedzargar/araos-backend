<?php

namespace App\Actions\PreInvoice;

use App\Enums\InvoiceStatus;
use App\Enums\ProductionBatchStatus;
use App\Models\Admin;
use App\Models\Invoice;
use App\Models\ProductionBatch;
use App\Support\DelayedOrderGate;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

/**
 * Recomputes an invoice's operations stage from the underlying state and
 * advances the status when the conditions are met. Called by the actions that
 * change that state (supply delivered, production completed) so the status is
 * stored, never derived on read.
 *
 *   supply (warehouse approved) → production
 *   production (+ all batches completed) → ready_for_delivery
 *
 * The supply order's invoice-upload and final-settlement stages do not block
 * the invoice status.
 */
class SyncInvoiceStageAction
{
    public function execute(Invoice $invoice): Invoice
    {
        $invoice = $invoice->fresh();

        if ($invoice->status === InvoiceStatus::FinanceApproved
            && $invoice->supply_done) {
            $invoice = (new TransitionInvoiceStatusAction)->execute($invoice, InvoiceStatus::Supply);
        }

        if ($invoice->status === InvoiceStatus::Supply
            && $invoice->supply_done) {
            $invoice = (new TransitionInvoiceStatusAction)->execute($invoice, InvoiceStatus::Production);
        }

        if ($invoice->status === InvoiceStatus::Production
            && $this->allBatchesCompleted($invoice)
            && ! (new DelayedOrderGate)->hasOpenDelays($invoice)) {
            $invoice = (new TransitionInvoiceStatusAction)->execute($invoice, InvoiceStatus::ReadyForDelivery);

            $actor = Notifier::actor();
            $recipients = Notifier::withPermission(
                'production.deliveries.view',
                'production.deliveries.manage',
                'sales.leads.super-negotiator',
            );

            if ($invoice->created_by) {
                $recipients->push(Admin::find($invoice->created_by));
            }

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::orderReadyForDelivery($invoice, $actor),
                $actor,
            );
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
