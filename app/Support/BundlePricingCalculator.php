<?php

namespace App\Support;

use App\Models\Bundle;
use App\Models\Product;

class BundlePricingCalculator
{
    /**
     * Compute a bundle's customer price, supply (cost) price and profit margin.
     *
     * Nodes = every BOM row at any depth + brandings (alternatives are excluded,
     * they do not affect price or availability). Dollar is the calculation source.
     *
     *   cost_total   = Σ(quantity × chosen supplier dollar price)
     *   sale_total   = Σ(quantity × sale dollar price)
     *   extra_amount = sale_total × (operations extra_fees %)
     *   bundle price = sale_total + extra_amount
     *   margin       = (sale_total − cost_total) / sale_total (extra fees excluded)
     *
     * A node without a chosen supplier makes the supply price null; a node
     * without a sale price makes the customer price null. The bundle is only
     * sellable when every node has both, the margin is at least 30% and the
     * operation details (assemble_time + extra_fees) are set.
     *
     * @param  array<int, float|null>  $salePriceOverrides  product_id => sale dollar
     * @return array{supply_price_dollar: float|null, sale_price_dollar: float|null, profit_margin: float|null, supply_price_toman: float|null, sale_price_toman: float|null, is_sellable: bool}
     */
    public function calculate(Bundle $bundle, array $salePriceOverrides = []): array
    {
        $saleTotal = 0.0;
        $costTotal = 0.0;
        $allSalePriced = true;
        $allCostKnown = true;

        foreach ($this->nodes($bundle) as $node) {
            $product = $node['product'];
            $quantity = $node['quantity'];

            $sale = array_key_exists($product->getKey(), $salePriceOverrides)
                ? $salePriceOverrides[$product->getKey()]
                : $product->salePriceDollar();

            $cost = $product->supplyPriceDollar();

            if ($sale === null) {
                $allSalePriced = false;
            } else {
                $saleTotal += $sale * $quantity;
            }

            if ($cost === null) {
                $allCostKnown = false;
            } else {
                $costTotal += $cost * $quantity;
            }
        }

        $extraFees = $bundle->extra_fees !== null ? (float) $bundle->extra_fees : null;
        $extraAmount = $extraFees !== null ? $saleTotal * ($extraFees / 100) : 0.0;

        $bundlePrice = $allSalePriced ? round($saleTotal + $extraAmount, 2) : null;
        $supplyPrice = $allCostKnown ? round($costTotal, 2) : null;

        $margin = $allSalePriced && $allCostKnown && $saleTotal > 0
            ? round(($saleTotal - $costTotal) / $saleTotal * 100, 2)
            : null;

        $isSellable = $allSalePriced
            && $allCostKnown
            && $margin !== null
            && $margin >= 30
            && $bundle->assemble_time !== null
            && $extraFees !== null;

        return [
            'supply_price_dollar' => $supplyPrice,
            'sale_price_dollar' => $bundlePrice,
            'profit_margin' => $margin,
            'supply_price_toman' => ExchangeRate::dollarToTomanValue($supplyPrice),
            'sale_price_toman' => ExchangeRate::dollarToTomanValue($bundlePrice),
            'is_sellable' => $isSellable,
        ];
    }

    /**
     * All priced nodes: BOM rows at any depth + brandings (alternatives excluded).
     *
     * @return array<int, array{product: Product, quantity: float}>
     */
    protected function nodes(Bundle $bundle): array
    {
        $nodes = [];

        foreach ($bundle->bomItems()->with('product')->get() as $item) {
            if ($item->product) {
                $nodes[] = ['product' => $item->product, 'quantity' => (float) $item->quantity];
            }
        }

        foreach ($bundle->brandings()->with('product')->get() as $branding) {
            if ($branding->product) {
                $nodes[] = ['product' => $branding->product, 'quantity' => 1.0];
            }
        }

        return $nodes;
    }
}
