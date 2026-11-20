<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Models\SupplyOrderPaymentOrder;
use Illuminate\Validation\ValidationException;

class PaySupplyOrderPaymentOrderAction
{
    public function execute(SupplyOrderPaymentOrder $order, array $data, ?int $adminId = null): SupplyOrderPaymentOrder
    {
        if ($order->status !== SupplyOrderPaymentOrderStatus::Pending) {
            throw ValidationException::withMessages([
                'payment_order' => 'این دستور پرداخت در وضعیت قابل پرداخت نیست.',
            ]);
        }

        $order->update([
            'status' => SupplyOrderPaymentOrderStatus::Paid->value,
            'paid_at' => now(),
            'payment_date' => $data['payment_date'] ?? now()->toDateString(),
            'method' => $data['method'] ?? $order->method,
            'reference' => $data['reference'] ?? $order->reference,
            'notes' => $data['notes'] ?? $order->notes,
            'receipt_media_id' => $data['receipt_media_id'] ?? $order->receipt_media_id,
            'cheque_media_id' => $data['cheque_media_id'] ?? $order->cheque_media_id,
        ]);

        $order->supplyOrder->syncFinalSettlementStage();

        return $order->fresh(['supplyOrder', 'request']);
    }
}
