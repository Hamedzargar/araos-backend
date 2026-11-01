<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Models\SupplyOrder;

/**
 * The supplier accepts a supply order (completes the required data). The order
 * moves to "in progress" (`buying` stage). The supplier may submit the invoice +
 * amount now or later.
 */
class AcceptSupplyOrderAction
{
    public function execute(SupplyOrder $order): SupplyOrder
    {
        $order->update(['supplier_accepted_at' => $order->supplier_accepted_at ?? now()]);

        $order->stages()
            ->where('key', SupplyOrderStageKey::Buying->value)
            ->update([
                'status' => SupplyOrderStageStatus::InProgress->value,
                'started_at' => now(),
            ]);

        return $order->fresh();
    }
}
