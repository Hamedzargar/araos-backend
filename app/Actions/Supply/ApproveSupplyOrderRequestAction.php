<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderRequestStatus;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderRequest;

/**
 * Finance approves a supplier request. The `buying` stage is completed and the
 * order is marked finance-approved.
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

        (new MarkSupplyOrderFinanceApprovedAction)->execute($order, $adminId);

        return $order->fresh();
    }
}
