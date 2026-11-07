<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderFinanceStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Models\SupplyOrder;

class MarkSupplyOrderFinanceApprovedAction
{
    public function execute(SupplyOrder $order, ?int $adminId = null): SupplyOrder
    {
        if ($order->finance_status === SupplyOrderFinanceStatus::Approved) {
            return $order->fresh();
        }

        $order->update([
            'finance_status' => SupplyOrderFinanceStatus::Approved->value,
            'finance_approved_at' => now(),
            'finance_approved_by' => $adminId,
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
