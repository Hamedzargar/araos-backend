<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderRequestStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderRequest;

/**
 * Finance approves a supplier request. The `buying` stage is completed.
 */
class ApproveSupplyOrderRequestAction
{
    public function execute(SupplyOrder $order, SupplyOrderRequest $request, ?int $adminId = null): SupplyOrder
    {
        $request->update([
            'status' => SupplyOrderRequestStatus::Approved->value,
            'approved_by' => $adminId,
            'approved_at' => now(),
        ]);

        $order->stages()
            ->where('key', SupplyOrderStageKey::Buying->value)
            ->update([
                'status' => SupplyOrderStageStatus::Done->value,
                'completed_at' => now(),
            ]);

        return $order->fresh();
    }
}
