<?php

namespace App\Actions\Production;

use App\Actions\PreInvoice\SyncInvoiceStageAction;
use App\Enums\SupplyOrderStatus;
use App\Enums\WarehouseStockMovementType;
use App\Models\Invoice;
use App\Models\StockMovement;
use App\Models\SupplyOrder;
use App\Models\WarehouseStock;
use Illuminate\Support\Facades\DB;

/**
 * Receipts a supply order into its warehouse and releases the supplier's held
 * capacity. A supply order is per product, so it has a single component;
 * partial delivery is supported via the delivered quantity.
 */
class DeliverSupplyOrderAction
{
    /**
     * @param  array<int, int>  $deliveries  invoice_item_component_id => delivered_quantity
     */
    public function execute(SupplyOrder $order, array $deliveries = [], ?int $createdBy = null): SupplyOrder
    {
        return DB::transaction(function () use ($order, $deliveries, $createdBy) {
            if ($order->status === SupplyOrderStatus::Delivered) {
                return $order;
            }

            $order->loadMissing('component');
            $component = $order->component;

            if ($component) {
                $target = $deliveries[$component->id] ?? $component->ordered_quantity;
                $quantity = $target - $component->delivered_quantity;

                if ($quantity > 0) {
                    $stock = WarehouseStock::firstOrCreate(
                        ['warehouse_id' => $order->warehouse_id, 'product_id' => $component->product_id],
                        ['on_hand' => 0, 'reserved' => 0],
                    );

                    $stock->increment('on_hand', $quantity);

                    StockMovement::create([
                        'warehouse_id' => $order->warehouse_id,
                        'product_id' => $component->product_id,
                        'type' => WarehouseStockMovementType::Receipt->value,
                        'quantity' => $quantity,
                        'reference_type' => SupplyOrder::class,
                        'reference_id' => $order->id,
                        'created_by' => $createdBy,
                    ]);

                    $component->update(['delivered_quantity' => $target]);

                    DB::table('product_supplier')
                        ->where('product_id', $component->product_id)
                        ->where('supplier_id', $order->supplier_id)
                        ->decrement('used_capacity', $quantity);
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
     * When every supply order of the invoice is delivered, flag `supply_done`
     * and let the stage sync advance the invoice.
     */
    protected function syncInvoice(int $invoiceId): void
    {
        $invoice = Invoice::find($invoiceId);

        if (! $invoice) {
            return;
        }

        $allDelivered = ! $invoice->supplyOrders()
            ->where('status', '!=', SupplyOrderStatus::Delivered->value)
            ->exists();

        if ($allDelivered && ! $invoice->supply_done) {
            $invoice->update(['supply_done' => true]);
        }

        (new SyncInvoiceStageAction)->execute($invoice);
    }
}
