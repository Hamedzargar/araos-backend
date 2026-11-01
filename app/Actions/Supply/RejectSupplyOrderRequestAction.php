<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderRequestStatus;
use App\Models\RejectionReason;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderRequest;

/**
 * Finance rejects a supplier request (reason + notes).
 */
class RejectSupplyOrderRequestAction
{
    public function execute(SupplyOrder $order, SupplyOrderRequest $request, int $reasonId, ?string $notes = null): SupplyOrder
    {
        $reason = RejectionReason::find($reasonId);

        $request->update([
            'status' => SupplyOrderRequestStatus::Rejected->value,
            'rejection_reason_id' => $reasonId,
            'rejection_reason_title' => $reason?->title,
            'rejection_notes' => $notes,
        ]);

        return $order->fresh();
    }
}
