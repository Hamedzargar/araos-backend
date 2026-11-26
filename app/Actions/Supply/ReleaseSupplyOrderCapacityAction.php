<?php

namespace App\Actions\Supply;

use App\Models\SupplyOrder;
use App\Support\SupplierCapacityLedger;

/**
 * Releases the supplier capacity still held by a supply order (the undelivered
 * remainder). Used when the order is delayed or can't be supplied.
 */
class ReleaseSupplyOrderCapacityAction
{
    public function execute(SupplyOrder $order): void
    {
        $component = $order->component;

        if (! $component) {
            return;
        }

        $remaining = (int) ($component->ordered_quantity ?: $component->quantity ?: 0) - $component->delivered_quantity;

        if ($remaining <= 0) {
            return;
        }

        (new SupplierCapacityLedger)->release(
            $component->product_id,
            $order->supplier_id,
            $remaining,
        );
    }
}
