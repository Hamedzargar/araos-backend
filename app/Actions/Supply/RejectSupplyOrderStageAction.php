<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Models\RejectionReason;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderRejection;

/**
 * The supplier rejects a supply order at a given stage (may happen at any stage,
 * even after accepting). The log records the stage + the state it was in.
 */
class RejectSupplyOrderStageAction
{
    public function execute(
        SupplyOrder $order,
        SupplyOrderStageKey $stage,
        int $reasonId,
        ?string $notes = null,
        ?int $adminId = null,
    ): SupplyOrderRejection {
        $reason = RejectionReason::find($reasonId);

        $stageRow = $order->stages()->where('key', $stage->value)->first();
        $previousStatus = $stageRow?->status?->value ?? SupplyOrderStageStatus::Pending->value;

        $order->stages()
            ->where('key', $stage->value)
            ->update([
                'status' => SupplyOrderStageStatus::Rejected->value,
                'rejected_at' => now(),
            ]);

        (new ReleaseSupplyOrderCapacityAction)->execute($order);

        return $order->rejections()->create([
            'stage_key' => $stage->value,
            'stage_status' => $previousStatus,
            'rejection_reason_id' => $reasonId,
            'rejection_reason_title' => $reason?->title,
            'notes' => $notes,
            'rejected_by' => $adminId,
        ]);
    }
}
