<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionUnitStatus;
use App\Models\ProductionBatch;
use App\Models\RejectionReason;
use App\Notifications\ProductionStoppedNotification;
use App\Support\ProductionManagerNotifier;
use Illuminate\Support\Facades\DB;

class StopProductionBatchAction
{
    public function execute(ProductionBatch $batch, array $data, ?int $actorId = null): ProductionBatch
    {
        if ($batch->status === ProductionBatchStatus::Stopped) {
            return $batch->fresh(['slot', 'units']);
        }

        $reasonTitle = null;
        $reason = $data['reason'] ?? null;

        if (! empty($data['reason_id'])) {
            $reasonModel = RejectionReason::find($data['reason_id']);

            if ($reasonModel) {
                $reasonTitle = $reasonModel->title;
                $reason = $reasonModel->title;
            }
        }

        $notes = $data['notes'] ?? null;
        $referredTo = $data['referred_to'] ?? null;

        DB::transaction(function () use ($batch, $data, $reason, $reasonTitle, $notes, $referredTo, $actorId) {
            $batch->slot()->decrement('consumed_capacity', $batch->capacity_minutes);

            $batch->units()
                ->whereIn('status', [ProductionUnitStatus::Queued->value, ProductionUnitStatus::Assembled->value])
                ->update(['status' => ProductionUnitStatus::Stopped->value]);

            $batch->update([
                'status' => ProductionBatchStatus::Stopped->value,
                'stopped_at' => now(),
                'stop_reason' => $reason,
                'stop_reason_id' => $data['reason_id'] ?? null,
                'stop_reason_title' => $reasonTitle,
                'stop_notes' => $notes,
                'stopped_by' => $actorId,
                'referred_at' => now(),
                'referred_to' => $referredTo,
            ]);
        });

        ProductionManagerNotifier::send(
            ProductionManagerNotifier::recipients($actorId, $referredTo),
            new ProductionStoppedNotification(
                $batch->id,
                $reason ?? 'بدون علت',
                $notes,
                $actorId,
            ),
        );

        return $batch->fresh(['slot', 'units']);
    }
}
