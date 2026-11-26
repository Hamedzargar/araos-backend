<?php

namespace App\Support;

use App\Enums\ProductionBatchStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\Invoice;
use App\Models\ProductionBatch;
use App\Models\SupplyOrder;
use Illuminate\Validation\ValidationException;

/**
 * Blocks delivery while any delayed supply order or delayed production batch
 * is still open. The invoice badge is recomputed by SyncInvoiceDelayAction.
 */
class DelayedOrderGate
{
    public function hasOpenDelays(Invoice $invoice): bool
    {
        $invoice->loadMissing(['supplyOrders', 'productionBatches']);

        return $invoice->supplyOrders
            ->where('is_delayed', true)
            ->contains(fn (SupplyOrder $order) => ! in_array($order->status, [
                SupplyOrderStatus::Delivered,
                SupplyOrderStatus::Cancelled,
            ], true))
            || $invoice->productionBatches
                ->where('is_delayed', true)
                ->contains(fn (ProductionBatch $batch) => ! in_array($batch->status, [
                    ProductionBatchStatus::Completed,
                    ProductionBatchStatus::Cancelled,
                ], true));
    }

    public function assertClear(Invoice $invoice): void
    {
        if ($this->hasOpenDelays($invoice)) {
            throw ValidationException::withMessages([
                'invoice' => 'این سفارش تا تکمیل تامین‌ها و بچ‌های تاخیری قابل تحویل نیست.',
            ]);
        }
    }
}
