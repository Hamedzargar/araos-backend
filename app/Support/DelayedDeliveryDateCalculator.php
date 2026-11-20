<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductionSlot;
use App\Models\SupplierQuote;
use App\Models\SupplierQuoteLeadTime;
use Carbon\Carbon;

/**
 * Calculates the delayed delivery date for an operation decision.
 *
 * The date is the later of the supply lead time and the production shift date,
 * plus the configured buffer. The supply lead time is read from the chosen
 * supplier's systematic quote for the product.
 */
class DelayedDeliveryDateCalculator
{
    public function calculate(
        ?Product $product,
        ?int $supplierId,
        ?ProductionSlot $slot,
        int $quantity = 1,
    ): ?Carbon {
        $supplyDate = $this->supplyDate($product, $supplierId, $quantity);
        $shiftDate = $slot?->date?->copy();

        if ($supplyDate === null && $shiftDate === null) {
            return null;
        }

        $base = collect([$supplyDate, $shiftDate])->filter()->max();

        return $base?->copy()->addDays((int) config('production.buffer_days', 1));
    }

    /**
     * The material-ready date from the supplier's systematic lead time.
     */
    public function supplyDateFor(?Product $product, ?int $supplierId, int $quantity = 1): ?Carbon
    {
        return $this->supplyDate($product, $supplierId, $quantity);
    }

    protected function supplyDate(?Product $product, ?int $supplierId, int $quantity): ?Carbon
    {
        if (! $product || ! $supplierId) {
            return null;
        }

        $quote = SupplierQuote::query()
            ->where('product_id', $product->getKey())
            ->where('supplier_id', $supplierId)
            ->where('can_supply', true)
            ->whereNotNull('price_ttl')
            ->where('price_ttl', '>', now())
            ->where(fn ($query) => $query
                ->whereNotNull('offered_price')
                ->orWhereNotNull('offered_price_dollar'))
            ->latest('id')
            ->with('leadTimes')
            ->first();

        if (! $quote) {
            return null;
        }

        $days = $this->leadTimeDays($quote, $quantity);

        return $days !== null ? Carbon::today()->addDays($days) : null;
    }

    protected function leadTimeDays(SupplierQuote $quote, int $quantity): ?int
    {
        $tiers = $quote->leadTimes
            ->filter(fn (SupplierQuoteLeadTime $leadTime) => $leadTime->normal_days !== null)
            ->sortBy(fn (SupplierQuoteLeadTime $leadTime) => $leadTime->max_quantity ?? PHP_INT_MAX)
            ->values();

        if ($tiers->isEmpty()) {
            return null;
        }

        $matching = $tiers->first(
            fn (SupplierQuoteLeadTime $leadTime) => $leadTime->max_quantity === null
                || $leadTime->max_quantity >= $quantity
        );

        if ($matching) {
            return (int) $matching->normal_days;
        }

        $largest = $tiers->last();
        $max = (int) ($largest->max_quantity ?? 0);

        if ($max <= 0) {
            return (int) $largest->normal_days;
        }

        $multiplier = (int) ceil($quantity / $max);

        return (int) $largest->normal_days * max(1, $multiplier);
    }
}
