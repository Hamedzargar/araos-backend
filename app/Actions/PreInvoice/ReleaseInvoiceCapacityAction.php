<?php

namespace App\Actions\PreInvoice;

use App\Enums\ProductionBatchStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\Invoice;
use App\Models\ProductionBatch;
use App\Models\SupplyOrder;
use Illuminate\Support\Facades\DB;

/**
 * Releases everything an invoice reserved: production slot capacity and the
 * supplier capacity held by its supply orders.
 */
class ReleaseInvoiceCapacityAction
{
    public function execute(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $batches = ProductionBatch::query()
                ->whereHas('invoiceItem', fn ($q) => $q->where('invoice_id', $invoice->id))
                ->whereNotIn('status', [
                    ProductionBatchStatus::Cancelled->value,
                    ProductionBatchStatus::Completed->value,
                ])
                ->get();

            foreach ($batches as $batch) {
                $batch->slot()->decrement('consumed_capacity', $batch->capacity_minutes);
                $batch->update(['status' => ProductionBatchStatus::Cancelled->value]);
            }

            $orders = SupplyOrder::query()
                ->where('invoice_id', $invoice->id)
                ->where('status', SupplyOrderStatus::Ordered->value)
                ->with('component')
                ->get();

            foreach ($orders as $order) {
                $component = $order->component;

                if ($component) {
                    $remaining = $component->ordered_quantity - $component->delivered_quantity;

                    if ($remaining > 0) {
                        DB::table('product_supplier')
                            ->where('product_id', $component->product_id)
                            ->where('supplier_id', $order->supplier_id)
                            ->decrement('used_capacity', $remaining);
                    }
                }

                $order->update(['status' => SupplyOrderStatus::Cancelled->value]);
            }
        });
    }
}
