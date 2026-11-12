<?php

namespace App\Actions\Supply;

use App\Models\RejectionReason;
use App\Models\SupplyOrder;

/**
 * Records a delay: the supplier announces a new supply date. Stores both the
 * announced date and the system-calculated date, releases the supplier capacity,
 * and makes the announced date the new expected date. The stage stays in progress.
 */
class DelaySupplyOrderAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(SupplyOrder $order, array $data, ?int $adminId = null): SupplyOrder
    {
        $reason = RejectionReason::find($data['reason_id'] ?? null);

        $order->delays()->create([
            'reason_id' => $data['reason_id'] ?? null,
            'reason_title' => $reason?->title,
            'description' => $data['description'] ?? null,
            'announced_date' => $data['announced_date'] ?? null,
            'system_date' => $order->expected_date?->toDateString(),
            'created_by' => $adminId,
        ]);

        (new ReleaseSupplyOrderCapacityAction)->execute($order);

        if (! empty($data['announced_date'])) {
            $order->update([
                'expected_date' => $data['announced_date'],
                'promised_delivery_date' => null,
                'is_overdue' => false,
            ]);
        }

        return $order->fresh();
    }
}
