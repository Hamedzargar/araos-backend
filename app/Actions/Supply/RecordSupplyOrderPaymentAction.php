<?php

namespace App\Actions\Supply;

use App\Models\SupplyOrder;
use App\Models\SupplyOrderPayment;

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
        return $order->payments()->create([
            'amount' => $data['amount'],
            'method' => $data['method'] ?? null,
            'paid_at' => $data['paid_at'] ?? now(),
            'reference' => $data['reference'] ?? null,
            'bank_snapshot' => $data['bank_snapshot'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_by' => $adminId,
        ]);
    }
}
