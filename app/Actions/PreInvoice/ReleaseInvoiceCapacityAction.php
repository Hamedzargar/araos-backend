<?php

namespace App\Actions\PreInvoice;

use App\Actions\Supply\CancelSupplyOrderAction;
use App\Enums\ProductionBatchStatus;
use App\Enums\StockReservationStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStatus;
use App\Models\Invoice;
use App\Models\ProductionBatch;
use App\Models\StockReservation;
use App\Models\SupplyOrder;
use App\Models\WarehouseStock;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SupplyOrderWorkflow;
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

            $reservations = StockReservation::query()
                ->where('invoice_id', $invoice->id)
                ->whereIn('status', [
                    StockReservationStatus::Pending->value,
                    StockReservationStatus::Reserved->value,
                ])
                ->get();

            foreach ($reservations as $reservation) {
                $outstanding = $reservation->remaining();

                if ($reservation->status === StockReservationStatus::Reserved && $outstanding > 0) {
                    WarehouseStock::query()
                        ->where('warehouse_id', $reservation->warehouse_id)
                        ->where('product_id', $reservation->product_id)
                        ->decrement('reserved', $outstanding);
                }

                $reservation->update(['status' => StockReservationStatus::Released->value]);

                $actor = Notifier::actor();

                Notifier::toAdmins(
                    Notifier::withPermission(
                        'warehouses.manage',
                        'warehouses.manage.own',
                        'warehouses.view',
                    ),
                    NotificationCatalog::stockReservationChanged($reservation, 'released', $actor),
                    $actor,
                );
            }

            $orders = SupplyOrder::query()
                ->where('invoice_id', $invoice->id)
                ->whereNotIn('status', [
                    SupplyOrderStatus::Cancelled->value,
                    SupplyOrderStatus::Delivered->value,
                ])
                ->get();

            $workflow = new SupplyOrderWorkflow;

            foreach ($orders as $order) {
                if ($order->warehouse_status !== null) {
                    continue;
                }

                if (! $workflow->isDone($order, SupplyOrderStageKey::Buying)) {
                    (new CancelSupplyOrderAction)->execute($order);

                    continue;
                }

                $order->update([
                    'can_be_cancelled' => true,
                    'cancellation_requested_at' => now(),
                ]);
            }
        });
    }
}
