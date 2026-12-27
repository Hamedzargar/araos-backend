<?php

namespace App\Actions\Production;

use App\Actions\Supply\RecordOperationDecisionEventAction;
use App\Enums\DelayCause;
use App\Enums\ProductionScrapItemStatus;
use App\Enums\ProductionScrapRequestStatus;
use App\Enums\ProductionScrapType;
use App\Enums\ProductionUnitStatus;
use App\Enums\ScrapLocation;
use App\Models\Admin;
use App\Models\ProductionBatch;
use App\Models\ProductionScrapRequest;
use App\Models\Warehouse;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReportProductionScrapsAction
{
    public function execute(
        ProductionBatch $batch,
        array $items,
        ?int $adminId = null,
        ?string $notes = null,
        ScrapLocation $location = ScrapLocation::ProductionLine,
    ): array {
        return DB::transaction(function () use ($batch, $items, $adminId, $notes, $location) {
            $batch->loadMissing('items');

            $batchItems = $batch->items->keyBy('product_id');
            $normalized = [];
            $affected = 0;
            $reasons = [];

            foreach ($items as $row) {
                $productId = (int) ($row['product_id'] ?? 0);
                $quantity = (int) ($row['quantity'] ?? 0);
                $type = $row['type'] ?? ProductionScrapType::Scrap->value;
                $reason = $row['reason'] ?? null;

                $batchItem = $batchItems->get($productId);

                if (! $batchItem) {
                    throw ValidationException::withMessages([
                        'items' => 'یکی از اقلام انتخاب‌شده در BOM این سفارش وجود ندارد.',
                    ]);
                }

                if ($quantity <= 0 || $quantity > $batchItem->required_quantity) {
                    throw ValidationException::withMessages([
                        'items' => 'مقدار ضایعات باید بین ۱ و مقدار موردنیاز همان قلم باشد.',
                    ]);
                }

                $perUnit = max(1, (int) round($batchItem->required_quantity / max(1, $batch->quantity)));
                $affected = max($affected, (int) ceil($quantity / $perUnit));

                $normalized[] = [
                    'product_id' => $productId,
                    'quantity' => $quantity,
                    'type' => $type,
                    'reason' => $reason,
                ];

                if ($reason) {
                    $reasons[] = $reason;
                }
            }

            $queuedUnits = $batch->units()
                ->where('status', ProductionUnitStatus::Queued->value)
                ->count();

            $affected = min($affected, $queuedUnits, (int) $batch->quantity);

            $scrapRequest = ProductionScrapRequest::create([
                'production_batch_id' => $batch->id,
                'warehouse_id' => Warehouse::main()?->id,
                'status' => ProductionScrapRequestStatus::Pending->value,
                'affected_units' => $affected,
                'notes' => $notes,
                'requested_by' => $adminId,
            ]);

            foreach ($normalized as $row) {
                $scrapRequest->scraps()->create([
                    'source_type' => $batch->getMorphClass(),
                    'source_id' => $batch->id,
                    'product_id' => $row['product_id'],
                    'quantity' => $row['quantity'],
                    'issued_quantity' => 0,
                    'supply_quantity' => 0,
                    'type' => $row['type'],
                    'location' => $location->value,
                    'status' => ProductionScrapItemStatus::Pending->value,
                    'reason' => $row['reason'],
                    'created_by' => $adminId,
                ]);
            }

            if ($affected > 0) {
                $batch->units()
                    ->where('status', ProductionUnitStatus::Queued->value)
                    ->limit($affected)
                    ->update([
                        'status' => ProductionUnitStatus::Scrap->value,
                        'scrap_reason' => $reasons !== [] ? implode('، ', array_unique($reasons)) : null,
                    ]);

                $delayedBatch = (new SplitDelayedBatchAction)->execute(
                    $batch,
                    $affected,
                    $batch->slot()->firstOrFail(),
                    $adminId,
                    false,
                );

                $scrapRequest->update(['replacement_batch_id' => $delayedBatch->id]);

                (new RecordOperationDecisionEventAction)->execute(
                    $batch,
                    $location === ScrapLocation::WarehouseReceipt
                        ? DelayCause::Warehouse
                        : DelayCause::Production,
                    $affected,
                    $batch->invoiceItem?->invoice_id,
                );
            }

            $actor = $adminId ? Admin::find($adminId) : Notifier::actor();
            $totalQuantity = collect($normalized)->sum('quantity');

            Notifier::toAdmins(
                Notifier::withPermission(
                    'production.operations.manage',
                    'production.batches.manage',
                    'warehouses.manage',
                    'warehouses.manage.own',
                ),
                NotificationCatalog::productionScrapReported($batch, $scrapRequest, (int) $totalQuantity, $actor),
                $actor,
            );

            return [
                'request' => $scrapRequest->fresh(['scraps.product', 'replacementBatch']),
                'affected_units' => $affected,
            ];
        });
    }
}
