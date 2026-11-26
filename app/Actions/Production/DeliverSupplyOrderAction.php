<?php

namespace App\Actions\Production;

use App\Actions\PreInvoice\SyncInvoiceDelayAction;
use App\Actions\PreInvoice\SyncInvoiceStageAction;
use App\Enums\SupplyOrderStatus;
use App\Models\Invoice;
use App\Models\SupplyOrder;
use App\Support\SupplierCapacityLedger;
use Illuminate\Support\Facades\DB;

/**
 * Records the quantity the warehouse actually received. The delivered quantity is
 * stored on the component and the supplier's held capacity is released; stock is
 * receipted by the warehouse approval action.
 */
class DeliverSupplyOrderAction
{
    /**
     * @param  array<int, int>  $deliveries  invoice_item_component_id => delivered_quantity
     */
    public function execute(SupplyOrder $order, array $deliveries = [], ?int $createdBy = null): SupplyOrder
    {
        return DB::transaction(function () use ($order, $deliveries) {
            if ($order->status === SupplyOrderStatus::Delivered) {
                return $order;
            }

            $order->loadMissing('component');
            $component = $order->component;

            if ($component) {
                $target = $deliveries[$component->id] ?? $component->ordered_quantity;
                $quantity = max(0, $target - $component->delivered_quantity);

                if ($quantity > 0) {
                    $component->update(['delivered_quantity' => $target]);

                    // The supplier supplied it → release the held capacity.
                    (new SupplierCapacityLedger)->release(
                        $component->product_id,
                        $order->supplier_id,
                        $quantity,
                    );
                }
            }

            $fullyDelivered = $component === null
                || $component->delivered_quantity >= $component->ordered_quantity;

            $order->update([
                'status' => $fullyDelivered ? SupplyOrderStatus::Delivered->value : $order->status->value,
                'delivered_at' => $fullyDelivered ? now() : $order->delivered_at,
            ]);

            if ($fullyDelivered && $order->invoice_id) {
                $this->syncInvoice($order->invoice_id);
            }

            return $order->fresh('component');
        });
    }

    /**
     * When every supply order of the invoice is delivered, flag `supply_done`.
     */
    protected function syncInvoice(int $invoiceId): void
    {
        $invoice = Invoice::find($invoiceId);

        if (! $invoice) {
            return;
        }

        $allDelivered = $invoice->supplyOrders()
            ->where('status', SupplyOrderStatus::Delivered->value)
            ->exists()
            && ! $invoice->supplyOrders()
                ->whereNotIn('status', [
                    SupplyOrderStatus::Delivered->value,
                    SupplyOrderStatus::Cancelled->value,
                ])
                ->exists();

        if ($allDelivered && ! $invoice->supply_done) {
            $invoice->update(['supply_done' => true]);
        }

        (new SyncInvoiceDelayAction)->execute($invoice);
        (new SyncInvoiceStageAction)->execute($invoice);
    }
}
