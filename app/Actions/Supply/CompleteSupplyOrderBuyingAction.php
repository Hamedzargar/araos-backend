<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Models\SupplyOrder;

class CompleteSupplyOrderBuyingAction
{
    public function execute(SupplyOrder $order): SupplyOrder
    {
        $order->stages()
            ->where('key', SupplyOrderStageKey::Buying->value)
            ->update([
                'status' => SupplyOrderStageStatus::Done->value,
                'completed_at' => now(),
            ]);

        return $order->fresh();
    }
}
