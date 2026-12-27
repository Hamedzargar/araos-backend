<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Models\Admin;
use App\Models\SupplyOrderPaymentOrder;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Validation\ValidationException;

class ApproveSupplyOrderPaymentAction
{
    public function execute(SupplyOrderPaymentOrder $order, ?int $adminId = null): SupplyOrderPaymentOrder
    {
        if ($order->status !== SupplyOrderPaymentOrderStatus::Paid) {
            throw ValidationException::withMessages([
                'payment_order' => 'دستور پرداخت باید ابتدا پرداخت شده باشد.',
            ]);
        }

        if ($order->supplier_approved_at !== null) {
            return $order->fresh(['supplyOrder', 'request']);
        }

        $order->update([
            'supplier_approved_at' => now(),
            'supplier_approved_by' => $adminId,
        ]);

        (new CompleteSupplyOrderBuyingAction)->execute($order->supplyOrder);

        $order->supplyOrder->syncFinalSettlementStage();

        $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission(
                'supply.officer',
                'supply.printed-officer',
                'supply.manager',
                'supply.printed-manager',
                'finance.supply-order-payment-orders.manage',
            ),
            NotificationCatalog::supplyOrderPaymentOrderReviewed($order->supplyOrder, $order, true, null, $actor),
            $actor,
        );

        return $order->fresh(['supplyOrder', 'request']);
    }
}
