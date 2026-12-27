<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionSlotStatus;
use App\Enums\ProductionStopStatus;
use App\Models\Admin;
use App\Models\ProductionBatch;
use App\Models\ProductionSlot;
use App\Models\ProductionStop;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\ProductionManagerNotifier;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ResumeProductionAction
{
    public function execute(ProductionStop $stop, ?int $actorId = null): ProductionStop
    {
        if ($stop->status === ProductionStopStatus::Resumed) {
            return $stop->fresh();
        }

        DB::transaction(function () use ($stop, $actorId) {
            $now = now()->setTimezone('Asia/Tehran');
            $batches = $stop->batches()->with('slot')->get();

            foreach ($batches as $batch) {
                $previous = ProductionBatchStatus::tryFrom($batch->pivot->previous_status)
                    ?? ProductionBatchStatus::WaitingForProductionLine;

                $slot = $batch->slot;

                if ($slot !== null && $this->slotEnded($slot, $now)) {
                    $next = $this->nextOpenSlot($batch);

                    if ($next) {
                        $this->moveToSlot($batch, $slot, $next, $previous);
                    } else {
                        $batch->update([
                            'status' => ProductionBatchStatus::WaitingForProductionLine->value,
                            'needs_reschedule' => true,
                        ]);
                    }
                } else {
                    $batch->update([
                        'status' => $previous->value,
                        'needs_reschedule' => false,
                    ]);
                }

                $stop->batches()->updateExistingPivot($batch->id, [
                    'resumed_at' => now(),
                ]);
            }

            $stop->update([
                'status' => ProductionStopStatus::Resumed->value,
                'resumed_at' => now(),
                'resumed_by' => $actorId,
            ]);
        });

        $actor = $actorId ? Admin::find($actorId) : Notifier::actor();

        Notifier::toAdmins(
            ProductionManagerNotifier::recipients($actorId, $stop->referred_to),
            NotificationCatalog::productionResumed($stop, $actor),
            $actor,
        );

        return $stop->fresh(['reason', 'stopper', 'resumer', 'referredTo', 'batches']);
    }

    protected function slotEnded(ProductionSlot $slot, Carbon $now): bool
    {
        if ($slot->date === null || $slot->shift === null) {
            return false;
        }

        $start = Carbon::parse($slot->date->toDateString(), 'Asia/Tehran')
            ->setTimeFromTimeString($slot->shift->start());

        $end = $start->copy()->addMinutes($slot->shift->minutes());

        return $now->gte($end);
    }

    protected function nextOpenSlot(ProductionBatch $batch): ?ProductionSlot
    {
        $today = now()->setTimezone('Asia/Tehran')->toDateString();

        return ProductionSlot::query()
            ->where('status', ProductionSlotStatus::Open->value)
            ->whereDate('date', '>=', $today)
            ->where('id', '!=', $batch->production_slot_id)
            ->orderBy('date')
            ->orderBy('shift')
            ->get()
            ->first(fn (ProductionSlot $slot) => $slot->remainingCapacity() >= (int) $batch->capacity_minutes);
    }

    protected function moveToSlot(
        ProductionBatch $batch,
        ProductionSlot $oldSlot,
        ProductionSlot $newSlot,
        ProductionBatchStatus $previous,
    ): void {
        $oldSlot->update([
            'consumed_capacity' => max(0, (int) $oldSlot->consumed_capacity - (int) $batch->capacity_minutes),
        ]);

        $newSlot->increment('consumed_capacity', (int) $batch->capacity_minutes);

        $batch->update([
            'production_slot_id' => $newSlot->id,
            'status' => $previous->value,
            'needs_reschedule' => false,
        ]);
    }
}
