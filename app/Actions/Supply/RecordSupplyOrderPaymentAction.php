<?php

namespace App\Actions\Supply;

use App\Models\Admin;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderPayment;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

/**
 * Finance records a payment to the supplier. The amount is decided by finance
 * (may be less than the requested amount); multiple payments are allowed.
 */
class RecordSupplyOrderPaymentAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(SupplyOrder $order, array $data, ?int $adminId = null): SupplyOrderPayment
    {
        $payment = $order->payments()->create([
            'amount' => $data['amount'],
            'method' => $data['method'] ?? null,
            'paid_at' => $data['paid_at'] ?? now(),
            'reference' => $data['reference'] ?? null,
            'bank_snapshot' => $data['bank_snapshot'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_by' => $adminId,
        ]);

        $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission(
                'supply.officer',
                'supply.printed-officer',
                'supply.manager',
                'supply.printed-manager',
                'finance.supply-order-payment-orders.manage',
            ),
            NotificationCatalog::supplyOrderPaymentRecorded($order, $payment, $actor),
            $actor,
        );

        return $payment;
    }
}
