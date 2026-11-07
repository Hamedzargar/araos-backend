<?php

namespace App\Support;

use App\Models\SupplierQuote;
use App\Models\SupplyOrder;

class SupplyOrderSystemAmount
{
    public function calculate(SupplyOrder $order): float
    {
        if ($order->final_amount !== null) {
            return (float) $order->final_amount;
        }

        $order->loadMissing('component');

        $component = $order->component;

        if (! $component) {
            return 0.0;
        }

        $quote = SupplierQuote::query()
            ->where('product_id', $component->product_id)
            ->where('supplier_id', $order->supplier_id)
            ->latest('submitted_at')
            ->first();

        if (! $quote || $quote->offered_price === null) {
            return 0.0;
        }

        return round((float) $quote->offered_price * (float) $component->ordered_quantity, 2);
    }
}
