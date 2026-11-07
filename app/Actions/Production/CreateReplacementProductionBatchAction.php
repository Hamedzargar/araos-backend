<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchSource;
use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionUnitStatus;
use App\Models\ProductionBatch;
use Illuminate\Support\Facades\DB;

class CreateReplacementProductionBatchAction
{
    public function execute(ProductionBatch $batch, int $units): ?ProductionBatch
    {
        return DB::transaction(function () use ($batch, $units) {
            $batch->loadMissing(['items', 'invoiceItem.bundle']);

            $originalQuantity = (int) $batch->quantity;
            $replaceUnits = min(max(0, $units), $originalQuantity);

            if ($replaceUnits <= 0) {
                return null;
            }

            $assembleTime = (int) ($batch->invoiceItem?->bundle?->assemble_time ?? 0);
            $remaining = $originalQuantity - $replaceUnits;

            $newBatch = ProductionBatch::create([
                'production_slot_id' => $batch->production_slot_id,
                'invoice_item_id' => $batch->invoice_item_id,
                'quantity' => $replaceUnits,
                'capacity_minutes' => $replaceUnits * $assembleTime,
                'source' => ProductionBatchSource::Manual->value,
                'status' => ProductionBatchStatus::WaitingForProductionLine->value,
                'production_line' => $batch->production_line?->value,
            ]);

            foreach ($batch->items as $item) {
                $perUnit = $item->required_quantity / max(1, $originalQuantity);
                $newBatch->items()->create([
                    'product_id' => $item->product_id,
                    'required_quantity' => (int) round($perUnit * $replaceUnits),
                ]);
            }

            for ($i = 1; $i <= $replaceUnits; $i++) {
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

            if ($remaining <= 0) {
                $attributes['status'] = ProductionBatchStatus::Stopped->value;
                $attributes['stopped_at'] = $batch->stopped_at ?? now();
                $attributes['stop_reason'] = $batch->stop_reason ?? 'همه واحدهای این بچ ضایعات شد و به بچ جایگزین منتقل شد.';
            }

            $batch->update($attributes);

            return $newBatch->fresh(['items', 'units']);
        });
    }
}
