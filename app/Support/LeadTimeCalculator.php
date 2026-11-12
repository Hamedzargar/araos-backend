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
     * Products in the bundle that cannot be scheduled, with the reason.
     *
     * Reasons:
     * - `no_supplier`  no primary supplier (or inquiries disabled)
     * - `no_quote`     the primary supplier has no quote
     * - `no_lead_time` the quote has no tier for the requested timing
     * - `capacity`     no tier covers the required quantity
     *
     * @return array<int, array{product: Product, reason: string, required: float, max: float|null}>
     */
    public function unavailableProducts(
        Bundle $bundle,
        float $orderQuantity,
        DeliveryTiming $timing,
        BundleSelectionResolver $resolver,
    ): array {
        $unavailable = [];

        foreach ($resolver->lines($bundle) as $line) {
            $requiredQuantity = $orderQuantity * $line['quantity'];
            $result = $this->productLeadTimeResult($line['product'], $requiredQuantity, $timing);

            if ($result['days'] === null) {
                $unavailable[] = [
                    'product' => $line['product'],
                    'reason' => $result['reason'],
                    'required' => $requiredQuantity,
                    'max' => $result['max'],
                ];
            }
        }

        return $unavailable;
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
        return $this->productLeadTimeResult($product, $requiredQuantity, $timing)['days'];
    }

    /**
     * Lead time plus the reason when the product cannot be scheduled.
     *
     * @return array{days: int|null, reason: string|null, max: float|null}
     */
    protected function productLeadTimeResult(Product $product, float $requiredQuantity, DeliveryTiming $timing): array
    {
        $primary = $product->primarySupplier()->first();

        if (! $primary || ! $primary->pivot->inquiries_enabled) {
            return ['days' => null, 'reason' => 'no_supplier', 'max' => null];
        }

        $quote = $product->latestQuotes()->firstWhere('supplier_id', $primary->getKey());

        if (! $quote) {
            return ['days' => null, 'reason' => 'no_quote', 'max' => null];
        }

        $column = $timing === DeliveryTiming::Vip ? 'vip_days' : 'normal_days';

        $tiers = $quote->leadTimes
            ->filter(fn (SupplierQuoteLeadTime $leadTime) => $leadTime->{$column} !== null);

        if ($tiers->isEmpty()) {
            return ['days' => null, 'reason' => 'no_lead_time', 'max' => null];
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
            return ['days' => (int) $matching->{$column}, 'reason' => null, 'max' => null];
        }

        if ($unlimited) {
            return ['days' => (int) $unlimited->{$column}, 'reason' => null, 'max' => null];
        }

        $max = $numeric->isNotEmpty() ? (float) $numeric->last()->max_quantity : null;

        return ['days' => null, 'reason' => 'capacity', 'max' => $max];
    }
}
