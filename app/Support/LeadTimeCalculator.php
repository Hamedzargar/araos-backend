<?php

namespace App\Support;

use App\Enums\DeliveryTiming;
use App\Models\Bundle;
use App\Models\Product;
use App\Models\SupplierQuoteLeadTime;
use Carbon\Carbon;

/**
 * Selection-aware max lead time for a pre-invoice line.
 *
 * For every included product the required quantity (order quantity × per-bundle
 * quantity) is matched against the chosen supplier's lead-time tiers:
 * - the smallest tier whose max_quantity >= required quantity wins
 * - when no tier covers it, the largest tier is scaled by
 *   ceil(required quantity / largest max_quantity)
 * The bundle's lead time is the max across its lines; VIP uses vip_days.
 */
class LeadTimeCalculator
{
    /**
     * Max lead time (days) for a bundle line, or null when unknown.
     */
    public function calculate(
        Bundle $bundle,
        float $orderQuantity,
        DeliveryTiming $timing,
        BundleSelectionResolver $resolver,
    ): ?int {
        $maxDays = null;

        foreach ($resolver->lines($bundle) as $line) {
            $requiredQuantity = $orderQuantity * $line['quantity'];

            $days = $this->productLeadTime($line['product'], $requiredQuantity, $timing);

            // A product that no tier can support makes the whole bundle unschedulable.
            if ($days === null) {
                return null;
            }

            $maxDays = $maxDays === null ? $days : max($maxDays, $days);
        }

        return $maxDays;
    }

    /**
     * Earliest allowed delivery date (today + max lead time).
     */
    public function earliestDate(
        Bundle $bundle,
        float $orderQuantity,
        DeliveryTiming $timing,
        BundleSelectionResolver $resolver,
    ): ?Carbon {
        $days = $this->calculate($bundle, $orderQuantity, $timing, $resolver);

        return $days === null ? null : Carbon::today()->addDays($days);
    }

    /**
     * Lead time (days) for a product at a required quantity.
     */
    public function productLeadTimeDays(Product $product, float $requiredQuantity, DeliveryTiming $timing = DeliveryTiming::Normal): ?int
    {
        return $this->productLeadTime($product, $requiredQuantity, $timing);
    }

    /**
     * Lead time of the chosen (primary) supplier for a required quantity.
     */
    protected function productLeadTime(Product $product, float $requiredQuantity, DeliveryTiming $timing): ?int
    {
        $primary = $product->primarySupplier()->first();

        if (! $primary || ! $primary->pivot->inquiries_enabled) {
            return null;
        }

        $quote = $product->latestQuotes()->firstWhere('supplier_id', $primary->getKey());

        if (! $quote) {
            return null;
        }

        $column = $timing === DeliveryTiming::Vip ? 'vip_days' : 'normal_days';

        $tiers = $quote->leadTimes
            ->filter(fn (SupplierQuoteLeadTime $leadTime) => $leadTime->{$column} !== null);

        if ($tiers->isEmpty()) {
            return null;
        }

        $unlimited = $tiers->first(fn (SupplierQuoteLeadTime $leadTime) => $leadTime->max_quantity === null);
        $numeric = $tiers
            ->filter(fn (SupplierQuoteLeadTime $leadTime) => $leadTime->max_quantity !== null)
            ->sortBy(fn (SupplierQuoteLeadTime $leadTime) => (float) $leadTime->max_quantity)
            ->values();

        $matching = $numeric->first(
            fn (SupplierQuoteLeadTime $leadTime) => (float) $leadTime->max_quantity >= $requiredQuantity
        );

        if ($matching) {
            return (int) $matching->{$column};
        }

        if ($unlimited) {
            return (int) $unlimited->{$column};
        }

        // No tier covers the requested quantity: the supplier cannot support it.
        return null;
    }
}
