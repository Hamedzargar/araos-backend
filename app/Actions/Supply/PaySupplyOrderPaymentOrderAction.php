<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Models\Admin;
use App\Models\SupplyOrderPaymentOrder;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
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

        $actor = $adminId ? Admin::find($adminId) : Notifier::actor();
        $recipients = Notifier::withPermission(
            'supply.officer',
            'supply.printed-officer',
            'supply.manager',
            'supply.printed-manager',
            'finance.supply-order-payment-orders.manage',
        );

        if ($order->supplyOrder?->supplier?->assigned_admin_id) {
            $recipients->push(Admin::find($order->supplyOrder->supplier->assigned_admin_id));
        }

        Notifier::toAdmins(
            $recipients,
            NotificationCatalog::supplyOrderPaymentOrderPaid($order->supplyOrder, $order, $actor),
            $actor,
        );

        return $order->fresh(['supplyOrder', 'request']);
    }
}
