<?php

namespace App\Actions\Production;

use App\Actions\Supply\CreateSupplyOrderAction;
use App\Enums\ProductionScrapItemStatus;
use App\Enums\ProductionScrapRequestStatus;
use App\Enums\StockReservationStatus;
use App\Enums\SupplyOrderWarehouseStatus;
use App\Enums\WarehouseStockMovementType;
use App\Models\Admin;
use App\Models\ProductionScrapRequest;
use App\Models\Scrap;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResolveProductionScrapRequestAction
{
    public function execute(ProductionScrapRequest $request, ?int $adminId = null): ProductionScrapRequest
    {
        return DB::transaction(function () use ($request, $adminId) {
            $request->loadMissing(['scraps.product', 'scraps.supplyOrder', 'batch.invoiceItem']);

            if ($request->status === ProductionScrapRequestStatus::Completed) {
                return $request->fresh(['scraps.product', 'scraps.supplyOrder', 'batch', 'replacementBatch']);
            }

            $warehouse = $request->warehouse_id
                ? Warehouse::find($request->warehouse_id)
                : Warehouse::main();

            if (! $warehouse) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'انبار اصلی تعریف نشده است.',
                ]);
            }

            $invoiceId = $request->batch?->invoiceItem?->invoice_id;

            foreach ($request->scraps as $scrap) {
                if ($scrap->status === ProductionScrapItemStatus::Issued) {
                    continue;
                }

                $product = $scrap->product;

                if (! $product) {
                    continue;
                }

                if ($scrap->supply_order_id) {
                    $order = $scrap->supplyOrder;
                    $received = $order !== null
                        && in_array($order->warehouse_status, [
                            SupplyOrderWarehouseStatus::Accepted,
                            SupplyOrderWarehouseStatus::AcceptedWithIssues,
                        ], true)
                        && (int) $order->accepted_quantity >= (int) $scrap->supply_quantity;

                    if (! $received) {
                        $scrap->update(['status' => ProductionScrapItemStatus::SupplyPending->value]);

                        continue;
                    }

                    $reservation = StockReservation::query()
                        ->where('supply_order_id', $order->id)
                        ->where('status', StockReservationStatus::Reserved->value)
                        ->first();

                    $issue = $reservation
                        ? $this->issue($reservation, (int) $scrap->supply_quantity, $request, $adminId)
                        : 0;

                    if ($issue < (int) $scrap->supply_quantity) {
                        $scrap->update(['status' => ProductionScrapItemStatus::SupplyPending->value]);

                        continue;
                    }

                    $scrap->update([
                        'issued_quantity' => (int) $scrap->issued_quantity + $issue,
                        'supply_quantity' => 0,
                        'status' => ProductionScrapItemStatus::Issued->value,
                    ]);

                    continue;
                }

                $remaining = (int) $scrap->quantity - (int) $scrap->issued_quantity;

                if ($remaining <= 0) {
                    $scrap->update(['status' => ProductionScrapItemStatus::Issued->value]);

                    continue;
                }

                $issued = 0;

                if ($invoiceId !== null) {
                    $reservations = StockReservation::query()
                        ->where('invoice_id', $invoiceId)
                        ->where('product_id', $product->id)
                        ->where('status', StockReservationStatus::Reserved->value)
                        ->orderBy('id')
                        ->get();

                    foreach ($reservations as $reservation) {
                        if ($remaining <= 0) {
                            break;
                        }

                        $issue = $this->issue($reservation, $remaining, $request, $adminId);
                        $issued += $issue;
                        $remaining -= $issue;
                    }
                }

                if ($issued > 0) {
                    $scrap->increment('issued_quantity', $issued);
                }

                if ($remaining <= 0) {
                    $scrap->update(['status' => ProductionScrapItemStatus::Issued->value]);

                    continue;
                }

                $supplier = $product->primarySupplier()->first();

                if (! $supplier) {
                    throw ValidationException::withMessages([
                        'items' => "برای تامین «{$product->displayName()}» تامین‌کننده فعالی ثبت نشده است.",
                    ]);
                }

                $order = (new CreateSupplyOrderAction)->execute(
                    $product->id,
                    $remaining,
                    $supplier->id,
                    $warehouse->id,
                    $invoiceId,
                    $adminId,
                );

                $scrap->update([
                    'supply_order_id' => $order->id,
                    'supply_quantity' => $remaining,
                    'status' => ProductionScrapItemStatus::SupplyPending->value,
                ]);
            }

            $request->refresh();
            $items = $request->scraps()->get();
            $allIssued = $items->isNotEmpty()
                && $items->every(fn (Scrap $scrap) => $scrap->status === ProductionScrapItemStatus::Issued);

            if ($allIssued) {
                $request->update([
                    'status' => ProductionScrapRequestStatus::Completed->value,
                    'completed_at' => now(),
                ]);
            } else {
                $request->update(['status' => ProductionScrapRequestStatus::AwaitingSupply->value]);
            }

            $actor = $adminId ? Admin::find($adminId) : Notifier::actor();
            $recipients = collect([$request->requester])
                ->merge(Notifier::withPermission('production.operations.manage', 'production.batches.manage'));

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::productionScrapResolved($request, $actor),
                $actor,
            );

            return $request->fresh(['scraps.product', 'scraps.supplyOrder', 'batch', 'replacementBatch']);
        });
    }

    /**
     * Issue a quantity from a reservation, keeping the warehouse counters in sync.
     */
    protected function issue(StockReservation $reservation, int $quantity, ProductionScrapRequest $request, ?int $adminId): int
    {
        $issue = min($reservation->remaining(), $quantity);

        if ($issue <= 0) {
            return 0;
        }

        $stock = WarehouseStock::firstOrCreate(
            ['warehouse_id' => $reservation->warehouse_id, 'product_id' => $reservation->product_id],
            ['on_hand' => 0, 'reserved' => 0],
        );

        $stock->decrement('on_hand', $issue);
        $stock->decrement('reserved', $issue);

        StockMovement::create([
            'warehouse_id' => $reservation->warehouse_id,
            'product_id' => $reservation->product_id,
            'type' => WarehouseStockMovementType::Issue->value,
            'quantity' => $issue,
            'reference_type' => ProductionScrapRequest::class,
            'reference_id' => $request->id,
            'created_by' => $adminId,
        ]);

        $reservation->increment('issued_quantity', $issue);

        if ($reservation->fresh()->remaining() <= 0) {
            $reservation->update(['status' => StockReservationStatus::Issued->value]);
        }

        return $issue;
    }
}
