<?php

namespace App\Actions\Production;

use App\Actions\Supply\CreateSupplyOrderAction;
use App\Enums\ProductionScrapItemStatus;
use App\Enums\ProductionScrapRequestStatus;
use App\Enums\SupplyOrderWarehouseStatus;
use App\Models\ProductionScrapRequest;
use App\Models\Scrap;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResolveProductionScrapRequestAction
{
    public function execute(ProductionScrapRequest $request, ?int $adminId = null): ProductionScrapRequest
    {
        return DB::transaction(function () use ($request, $adminId) {
            $request->loadMissing(['scraps.product', 'scraps.supplyOrder', 'batch']);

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

                    $issue = (new IssueWarehouseStockAction)->execute(
                        $warehouse->id,
                        $product->id,
                        (int) $scrap->supply_quantity,
                        ProductionScrapRequest::class,
                        $request->id,
                        $adminId,
                    );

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

                $issue = (new IssueWarehouseStockAction)->execute(
                    $warehouse->id,
                    $product->id,
                    $remaining,
                    ProductionScrapRequest::class,
                    $request->id,
                    $adminId,
                );

                if ($issue > 0) {
                    $scrap->increment('issued_quantity', $issue);
                    $remaining -= $issue;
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
                    null,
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
                $replacement = (new CreateReplacementProductionBatchAction)->execute(
                    $request->batch,
                    (int) $request->affected_units,
                );

                $request->update([
                    'status' => ProductionScrapRequestStatus::Completed->value,
                    'completed_at' => now(),
                    'replacement_batch_id' => $replacement?->id,
                ]);
            } else {
                $request->update(['status' => ProductionScrapRequestStatus::AwaitingSupply->value]);
            }

            return $request->fresh(['scraps.product', 'scraps.supplyOrder', 'batch', 'replacementBatch']);
        });
    }
}
