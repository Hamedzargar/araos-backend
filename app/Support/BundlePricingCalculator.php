<?php

namespace App\Support;

use App\Models\Bundle;
use App\Models\Product;

class BundlePricingCalculator
{
    /**
     * Compute a bundle's supply (cost), sale and final bundle prices.
     *
     * Nodes = every BOM row at any depth + brandings (alternatives are excluded,
     * they do not affect price or availability). Dollar is the calculation source.
     *
     *   supply_total = Σ(quantity × chosen supplier dollar price)
     *   sale_total   = Σ(quantity × sale dollar price)
     *   bundle price = sale_total + sale_total × (operations extra_fees %)
     *   margin       = (sale_total − supply_total) / sale_total
     *
     * The final bundle price is only produced when supply, sale and the
     * operation percentage are ALL present; otherwise it is null. The operation
     * percentage affects only the final bundle price (not supply or sale).
     *
     * @param  array<int, float|null>  $salePriceOverrides  product_id => sale dollar
     * @return array{supply_price_dollar: float|null, sale_price_dollar: float|null, bundle_price_dollar: float|null, profit_margin: float|null, supply_price_toman: float|null, sale_price_toman: float|null, bundle_price_toman: float|null, is_sellable: bool}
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

            $sale = $this->saleDollar($product, $salePriceOverrides);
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

        $supplyPrice = $allCostKnown ? round($costTotal, 2) : null;
        $salePrice = $allSalePriced ? round($saleTotal, 2) : null;

        // Final bundle price waits for supply + sale + operation percentage.
        $bundlePrice = $allCostKnown && $allSalePriced && $extraFees !== null
            ? round($saleTotal + ($saleTotal * ($extraFees / 100)), 2)
            : null;

        $margin = $allSalePriced && $allCostKnown && $saleTotal > 0
            ? round(($saleTotal - $costTotal) / $saleTotal * 100, 2)
            : null;

        $minMargin = (float) config('pricing.bundle_min_profit_margin', 30);

        $isSellable = $allCostKnown
            && $allSalePriced
            && $margin !== null
            && $margin >= $minMargin
            && $bundle->assemble_time !== null
            && $extraFees !== null;

        return [
            'supply_price_dollar' => $supplyPrice,
            'sale_price_dollar' => $salePrice,
            'bundle_price_dollar' => $bundlePrice,
            'profit_margin' => $margin,
            'supply_price_toman' => ExchangeRate::dollarToTomanValue($supplyPrice),
            'sale_price_toman' => ExchangeRate::dollarToTomanValue($salePrice),
            'bundle_price_toman' => ExchangeRate::dollarToTomanValue($bundlePrice),
            'is_sellable' => $isSellable,
        ];
    }

    /**
     * Preview-only projection. Bypasses the completeness gate by summing only
     * the nodes that already have BOTH a supply and a sale price (with the
     * proposed sale override applied); a missing operation percent counts as 0.
     * Nodes that are not priced yet are ignored, so the preview is never null
     * and never distorted by unpriced nodes.
     *
     * @param  array<int, float|null>  $salePriceOverrides  product_id => sale dollar
     * @return array{profit_margin: float, bundle_price_toman: float}
     */
    public function preview(Bundle $bundle, array $salePriceOverrides = []): array
    {
        $saleTotal = 0.0;
        $costTotal = 0.0;

        foreach ($this->nodes($bundle) as $node) {
            $product = $node['product'];
            $quantity = $node['quantity'];

            $sale = $this->saleDollar($product, $salePriceOverrides);
            $cost = $product->supplyPriceDollar();

            // Ignore nodes that aren't fully priced yet (no sale or no supply).
            if ($sale === null || $cost === null) {
                continue;
            }

            $saleTotal += $sale * $quantity;
            $costTotal += $cost * $quantity;
        }

        $extraFees = $bundle->extra_fees !== null ? (float) $bundle->extra_fees : 0.0;
        $bundlePrice = round($saleTotal + ($saleTotal * ($extraFees / 100)), 2);

        return [
            'profit_margin' => $saleTotal > 0
                ? round(($saleTotal - $costTotal) / $saleTotal * 100, 2)
                : 0.0,
            'bundle_price_toman' => ExchangeRate::dollarToTomanValue($bundlePrice),
        ];
    }

    /**
     * Flat breakdown of every priced node: BOM rows at any depth + brandings
     * (alternatives excluded). Each row carries its own supply/sale/margin.
     *
     * @param  array<int, float|null>  $salePriceOverrides  product_id => sale dollar
     * @return array<int, array{type: string, id: int, parent_id: int|null, product: Product|null, quantity: float, supply_price_dollar: float|null, sale_price_dollar: float|null, profit_margin: float|null, supply_price_toman: float|null, sale_price_toman: float|null}>
     */
    public function breakdown(Bundle $bundle, array $salePriceOverrides = []): array
    {
        $rows = array_map(
            fn (array $node) => $this->nodeRow($node, $salePriceOverrides),
            $this->nodes($bundle)
        );

        // Alternatives are shown for completeness but never affect the bundle price.
        $bomItems = $bundle->relationLoaded('bomItems')
            ? $bundle->bomItems
            : $bundle->bomItems()->get();

        $alternativeIds = [];

        foreach ($bomItems as $item) {
            foreach ($item->alternatives ?? [] as $alternative) {
                if (! empty($alternative['product_id'])) {
                    $alternativeIds[] = (int) $alternative['product_id'];
                }
            }
        }

        $alternativeProducts = Product::with('parent')
            ->whereIn('id', array_values(array_unique($alternativeIds)))
            ->get()
            ->keyBy('id');

        foreach ($bomItems as $item) {
            foreach ($item->alternatives ?? [] as $alternative) {
                $product = $alternativeProducts->get((int) ($alternative['product_id'] ?? 0));

                if ($product) {
                    $rows[] = $this->nodeRow([
                        'type' => 'alternative',
                        'id' => (int) $product->getKey(),
                        'parent_id' => (int) $item->id,
                        'product' => $product,
                        'quantity' => (float) ($alternative['quantity'] ?? 1),
                    ], $salePriceOverrides);
                }
            }
        }

        return $rows;
    }

    /**
     * @param  array{type: string, id: int, parent_id: int|null, product: Product, quantity: float}  $node
     * @param  array<int, float|null>  $salePriceOverrides
     * @return array<string, mixed>
     */
    protected function nodeRow(array $node, array $salePriceOverrides): array
    {
        $product = $node['product'];
        $sale = $this->saleDollar($product, $salePriceOverrides);
        $cost = $product->supplyPriceDollar();

        return [
            'type' => $node['type'],
            'id' => $node['id'],
            'parent_id' => $node['parent_id'],
            'product' => $product,
            'quantity' => $node['quantity'],
            'badge' => $node['type'] === 'alternative' ? 'جایگزین' : null,
            'supply_price_dollar' => $cost,
            'sale_price_dollar' => $sale,
            'profit_margin' => $this->margin($cost, $sale),
            'supply_price_toman' => ExchangeRate::dollarToTomanValue($cost),
            'sale_price_toman' => ExchangeRate::dollarToTomanValue($sale),
        ];
    }

    /**
     * All priced nodes: BOM rows at any depth + brandings (alternatives excluded).
     *
     * @return array<int, array{type: string, id: int, parent_id: int|null, product: Product, quantity: float}>
     */
    protected function nodes(Bundle $bundle): array
    {
        $nodes = [];

        $bomItems = $bundle->relationLoaded('bomItems')
            ? $bundle->bomItems
            : $bundle->bomItems()->with('product.parent')->get();

        foreach ($bomItems as $item) {
            if ($item->product) {
                $nodes[] = [
                    'type' => 'bom',
                    'id' => (int) $item->id,
                    'parent_id' => $item->parent_id !== null ? (int) $item->parent_id : null,
                    'product' => $item->product,
                    'quantity' => (float) $item->quantity,
                ];
            }
        }

        $brandings = $bundle->relationLoaded('brandings')
            ? $bundle->brandings
            : $bundle->brandings()->with('product.parent')->get();

        foreach ($brandings as $branding) {
            if ($branding->product) {
                $nodes[] = [
                    'type' => 'branding',
                    'id' => (int) $branding->id,
                    'parent_id' => null,
                    'product' => $branding->product,
                    'quantity' => 1.0,
                ];
            }
        }

        return $nodes;
    }

    /**
     * @param  array<int, float|null>  $salePriceOverrides
     */
    protected function saleDollar(Product $product, array $salePriceOverrides): ?float
    {
        if (array_key_exists($product->getKey(), $salePriceOverrides)) {
            return $salePriceOverrides[$product->getKey()];
        }

        return $product->salePriceDollar();
    }

    protected function margin(?float $supply, ?float $sale): ?float
    {
        if ($supply === null || $sale === null || $sale <= 0) {
            return null;
        }

        return round(($sale - $supply) / $sale * 100, 2);
    }
}
