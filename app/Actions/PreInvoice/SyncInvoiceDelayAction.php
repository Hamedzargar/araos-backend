<?php

namespace App\Actions\PreInvoice;

use App\Enums\DelayCause;
use App\Enums\ProductionBatchStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\Admin;
use App\Models\Invoice;
use App\Models\OperationDecision;
use App\Models\ProductionBatch;
use App\Models\SupplyOrder;
use App\Support\DelayedDeliveryDateCalculator;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Recomputes the invoice's delay badge from its supply orders and production
 * batches. The invoice is delayed while any delayed supply order or delayed
 * batch is still open. The delayed delivery date is the latest calculated date
 * across all open delayed items.
 */
class SyncInvoiceDelayAction
{
    public function execute(Invoice $invoice): Invoice
    {
        $invoice->loadMissing(['supplyOrders', 'productionBatches']);
        $wasDelayed = (bool) $invoice->is_delayed;

        $openSupply = $invoice->supplyOrders
            ->where('is_delayed', true)
            ->filter(fn (SupplyOrder $order) => ! $this->isSupplyOrderComplete($order));

        $openBatches = $invoice->productionBatches
            ->where('is_delayed', true)
            ->filter(fn (ProductionBatch $batch) => ! $this->isBatchComplete($batch));

        if ($openSupply->isEmpty() && $openBatches->isEmpty()) {
            $invoice->update([
                'is_delayed' => false,
                'delayed_delivery_date' => null,
                'delay_cause' => null,
            ]);

            if ($wasDelayed) {
                $actor = Notifier::actor();
                $recipients = Notifier::withPermission('sales.leads.super-negotiator');

                if ($invoice->created_by) {
                    $recipients->push(Admin::find($invoice->created_by));
                }

                Notifier::toAdmins(
                    $recipients,
                    NotificationCatalog::delayCleared($invoice, $actor),
                    $actor,
                );
            }

            return $invoice->fresh();
        }

        $cause = $this->earliestCause($invoice);
        $date = $this->latestDeliveryDate($openSupply, $openBatches);

        $invoice->update([
            'is_delayed' => true,
            'delayed_delivery_date' => $date?->toDateString(),
            'delay_cause' => $cause?->value,
        ]);

        return $invoice->fresh();
    }

    protected function isSupplyOrderComplete(SupplyOrder $order): bool
    {
        return $order->status === SupplyOrderStatus::Delivered;
    }

    protected function isBatchComplete(ProductionBatch $batch): bool
    {
        return in_array($batch->status, [
            ProductionBatchStatus::Completed,
            ProductionBatchStatus::Cancelled,
        ], true);
    }

    protected function earliestCause(Invoice $invoice): ?DelayCause
    {
        $causes = OperationDecision::query()
            ->where('invoice_id', $invoice->id)
            ->pluck('delay_cause')
            ->map(fn ($cause) => $cause instanceof DelayCause ? $cause : DelayCause::from($cause));

        return collect([DelayCause::Supply, DelayCause::Warehouse, DelayCause::Production])
            ->first(fn (DelayCause $cause) => $causes->contains($cause));
    }

    protected function latestDeliveryDate(Collection $openSupply, Collection $openBatches): ?Carbon
    {
        $calculator = new DelayedDeliveryDateCalculator;
        $dates = collect();

        foreach ($openSupply as $order) {
            $order->loadMissing('component.product');
            $decision = $this->decisionForSupplyOrder($order);

            $dates->push($calculator->calculate(
                $order->component?->product,
                $order->supplier_id,
                $decision?->productionSlot,
                (int) ($order->component?->ordered_quantity ?? 0),
            ));
        }

        foreach ($openBatches as $batch) {
            $batch->loadMissing('slot');
            $decision = $this->decisionForBatch($batch);

            foreach ($decision?->delayedSupplyOrders ?? collect() as $order) {
                $order->loadMissing('component.product');

                $dates->push($calculator->calculate(
                    $order->component?->product,
                    $order->supplier_id,
                    null,
                    (int) ($order->component?->ordered_quantity ?? 0),
                ));
            }

            $dates->push($calculator->calculate(null, null, $batch->slot, 0));
        }

        return $dates->filter()->max();
    }

    protected function decisionForSupplyOrder(SupplyOrder $order): ?OperationDecision
    {
        return OperationDecision::query()
            ->where('delayed_supply_order_id', $order->id)
            ->orWhereHas('delayedSupplyOrders', fn ($query) => $query->where('supply_orders.id', $order->id))
            ->with('productionSlot')
            ->latest('id')
            ->first();
    }

    protected function decisionForBatch(ProductionBatch $batch): ?OperationDecision
    {
        return OperationDecision::query()
            ->where('source_type', $batch::class)
            ->where('source_id', $batch->id)
            ->with(['delayedSupplyOrders.component.product', 'productionSlot'])
            ->latest('id')
            ->first();
    }
}
