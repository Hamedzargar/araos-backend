<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Models\RejectionReason;
use App\Models\SupplyOrderPaymentOrder;
use Illuminate\Validation\ValidationException;

/**
 * The supplier rejects a paid payment order. The rejected order is dead: it is
 * excluded from the active totals and cannot be paid or approved again. Finance
 * must create a new payment order on the same request.
 */
class RejectSupplyOrderPaymentOrderAction
{
    public function execute(
        SupplyOrderPaymentOrder $order,
        int $rejectionReasonId,
        ?string $notes = null,
        ?int $adminId = null,
    ): SupplyOrderPaymentOrder {
        if ($order->status !== SupplyOrderPaymentOrderStatus::Paid) {
            throw ValidationException::withMessages([
                'payment_order' => 'فقط دستور پرداخت پرداخت‌شده قابل رد شدن است.',
            ]);
        }

        if ($order->supplier_approved_at !== null) {
            throw ValidationException::withMessages([
                'payment_order' => 'این دستور پرداخت قبلاً توسط تامین‌کننده تایید شده است.',
            ]);
        }

        $reason = RejectionReason::find($rejectionReasonId);

        $order->update([
            'status' => SupplyOrderPaymentOrderStatus::Rejected->value,
            'rejection_reason_id' => $rejectionReasonId,
            'rejection_reason_title' => $reason?->title,
            'rejection_notes' => $notes,
            'rejected_at' => now(),
            'rejected_by' => $adminId,
        ]);

        $order->supplyOrder->syncFinalSettlementStage();

        return $order->fresh(['supplyOrder', 'request']);
    }
}
