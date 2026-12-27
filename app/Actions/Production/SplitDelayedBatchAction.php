<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchSource;
use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionUnitStatus;
use App\Models\Admin;
use App\Models\ProductionBatch;
use App\Models\ProductionSlot;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Splits a production batch at a control event: the original keeps the good
 * units and the delayed part becomes a new batch scheduled on the chosen
 * production slot. The delayed batch waits for supply or unreserved stock.
 */
class SplitDelayedBatchAction
{
    public function execute(
        ProductionBatch $batch,
        int $delayedUnits,
        ProductionSlot $slot,
        ?int $adminId = null,
        bool $checkCapacity = true,
    ): ProductionBatch {
        return DB::transaction(function () use ($batch, $delayedUnits, $slot, $checkCapacity, $adminId) {
            $batch->loadMissing('items', 'invoiceItem.bundle');

            $originalQuantity = (int) $batch->quantity;
            $splitUnits = min(max(0, $delayedUnits), $originalQuantity);

            if ($splitUnits <= 0) {
                throw ValidationException::withMessages([
                    'delayed_quantity' => 'مقدار تاخیر باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            $assembleTime = (int) ($batch->invoiceItem?->bundle?->assemble_time ?? 0);
            $requiredMinutes = $splitUnits * $assembleTime;

            if ($checkCapacity && $requiredMinutes > $slot->operationAvailableCapacity()) {
                throw ValidationException::withMessages([
                    'production_slot_id' => 'ظرفیت شیفت انتخاب‌شده برای این مقدار کافی نیست.',
                ]);
            }

            $remaining = $originalQuantity - $splitUnits;

            $newBatch = ProductionBatch::create([
                'production_slot_id' => $slot->id,
                'invoice_item_id' => $batch->invoice_item_id,
                'quantity' => $splitUnits,
                'capacity_minutes' => $requiredMinutes,
                'source' => ProductionBatchSource::Manual->value,
                'is_delayed' => true,
                'status' => ProductionBatchStatus::WaitingForWarehouseReceipt->value,
                'production_line' => $batch->production_line?->value,
            ]);

            $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('production.operations.manage', 'production.batches.manage'),
                NotificationCatalog::productionBatchDelayed($newBatch, $actor),
                $actor,
            );

            // The delayed batch consumes capacity on its new slot; the original
            // batch releases the same amount on its own slot. Keeping the slot's
            // consumed_capacity in sync with the batches is what makes repeated
            // decisions see the real remaining capacity.
            $slot->increment('consumed_capacity', $requiredMinutes);

            foreach ($batch->items as $item) {
                $perUnit = $item->required_quantity / max(1, $originalQuantity);
                $newBatch->items()->create([
                    'product_id' => $item->product_id,
                    'required_quantity' => (int) round($perUnit * $splitUnits),
                ]);
            }

            for ($i = 1; $i <= $splitUnits; $i++) {
                $newBatch->units()->create([
                    'assemble_barcode' => $newBatch->id.'-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                    'status' => ProductionUnitStatus::Queued->value,
                ]);
            }

            $attributes = [
                'quantity' => $remaining,
                'capacity_minutes' => $remaining * $assembleTime,
            ];

            foreach ($batch->items as $item) {
                $perUnit = $item->required_quantity / max(1, $originalQuantity);
                $item->update([
                    'required_quantity' => (int) round($perUnit * $remaining),
                ]);
            }

            $batch->units()
                ->where('status', ProductionUnitStatus::Scrap->value)
                ->limit($splitUnits)
                ->delete();

            if ($remaining <= 0) {
                $attributes['status'] = ProductionBatchStatus::Stopped->value;
                $attributes['stopped_at'] = now();
                $attributes['stop_reason'] = 'کل مقدار این بچ به بچ تاخیری منتقل شد.';
            }

            $batch->update($attributes);

            // Release the split units' capacity from the original batch's slot.
            $originalSlot = $batch->slot()->first();

            if ($originalSlot !== null) {
                $originalSlot->decrement('consumed_capacity', $requiredMinutes);
            }

            return $newBatch->fresh(['items', 'units']);
        });
    }
}
