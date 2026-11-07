<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionStopStatus;
use App\Models\ProductionBatch;
use App\Models\ProductionStop;
use App\Models\RejectionReason;
use App\Notifications\ProductionHaltedNotification;
use App\Support\ProductionManagerNotifier;
use Illuminate\Support\Facades\DB;

class HaltProductionAction
{
    public function execute(array $data, ?int $actorId = null): ProductionStop
    {
        $active = ProductionStop::query()
            ->where('status', ProductionStopStatus::Active->value)
            ->first();

        if ($active) {
            return $active->fresh();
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

        $stop = DB::transaction(function () use ($data, $reasonTitle, $notes, $referredTo, $actorId) {
            $stop = ProductionStop::create([
                'scope' => 'all',
                'reason_id' => $data['reason_id'] ?? null,
                'reason_title' => $reasonTitle,
                'notes' => $notes,
                'status' => ProductionStopStatus::Active->value,
                'stopped_by' => $actorId,
                'referred_to' => $referredTo,
                'started_at' => now(),
            ]);

            $batches = ProductionBatch::query()
                ->whereIn('status', [
                    ProductionBatchStatus::WaitingForProductionLine->value,
                    ProductionBatchStatus::WaitingForAssemble->value,
                    ProductionBatchStatus::Assembling->value,
                ])
                ->get();

            foreach ($batches as $batch) {
                $stop->batches()->attach($batch->id, [
                    'previous_status' => $batch->status->value,
                ]);

                $batch->update([
                    'status' => ProductionBatchStatus::Paused->value,
                    'needs_reschedule' => false,
                ]);
            }

            return $stop->load('batches');
        });

        ProductionManagerNotifier::send(
            ProductionManagerNotifier::recipients($actorId, $referredTo),
            new ProductionHaltedNotification(
                $stop->id,
                $reason ?? 'بدون علت',
                $notes,
                $stop->batches->count(),
                $actorId,
            ),
        );

        return $stop->fresh(['reason', 'stopper', 'resumer', 'referredTo', 'batches']);
    }
}
