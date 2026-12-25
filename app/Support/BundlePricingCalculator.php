<?php

namespace App\Support;

use App\Models\Bundle;
use App\Models\Product;

class BundlePricingCalculator
{
    /**
     * Base bundle pricing (default configuration):
     * - BOM rows at their default product + node quantity (custom_design included)
     * - alternatives excluded (default product is used)
     * - brandings excluded (optional add-ons)
     *
     * @param  array<int, float|null>  $salePriceOverrides  product_id => sale dollar
     * @return array{supply_price_dollar: float|null, sale_price_dollar: float|null, bundle_price_dollar: float|null, profit_margin: float|null, supply_price_rial: float|null, sale_price_rial: float|null, bundle_price_rial: float|null, is_sellable: bool}
     */
    public function calculate(Bundle $bundle, array $salePriceOverrides = []): array
    {
        $result = $this->simulate($bundle, new BundleSelectionResolver, $salePriceOverrides);

        $extraFees = $bundle->extra_fees !== null ? (float) $bundle->extra_fees : null;
        $minMargin = (float) config('pricing.bundle_min_profit_margin', 30);

        $isSellable = $result['supply_price_dollar'] !== null
            && $result['sale_price_dollar'] !== null
            && $result['profit_margin'] !== null
            && $result['profit_margin'] >= $minMargin
            && $bundle->assemble_time !== null
            && $extraFees !== null;

        return [
            'supply_price_dollar' => $result['supply_price_dollar'],
            'sale_price_dollar' => $result['sale_price_dollar'],
            'bundle_price_dollar' => $result['bundle_price_dollar'],
            'profit_margin' => $result['profit_margin'],
            'supply_price_rial' => $result['supply_price_rial'],
            'sale_price_rial' => $result['sale_price_rial'],
            'bundle_price_rial' => $result['bundle_price_rial'],
            'is_sellable' => $isSellable,
        ];
    }

    /**
     * Selection-aware pricing for a bundle. Used by the base calculation (empty
     * resolver), the sale-pricing simulator, and the sale-price preview.
     *
     * @param  array<int, float|null>  $salePriceOverrides  product_id => sale dollar
     * @return array{supply_price_dollar: float|null, sale_price_dollar: float|null, bundle_price_dollar: float|null, profit_margin: float|null, supply_price_rial: float|null, sale_price_rial: float|null, bundle_price_rial: float|null, extra_fees: float|null, extra_fees_amount_dollar: float|null, extra_fees_amount_rial: float|null, required_moq: int|null, missing_product_ids: array<int, int>, lines: array<int, array<string, mixed>>}
     */
    public function simulate(
        Bundle $bundle,
        BundleSelectionResolver $resolver,
        array $salePriceOverrides = [],
        bool $ignoreUnpriced = false,
        bool $ignoreMissingCost = false,
    ): array {
        $saleTotal = 0.0;
        $costTotal = 0.0;
        $allSalePriced = true;
        $allCostKnown = true;
        $missing = [];
        $lines = [];

        foreach ($resolver->lines($bundle) as $line) {
            $product = $line['product'];
            $quantity = $line['quantity'];
            $sale = $this->saleDollar($product, $salePriceOverrides);
            $cost = $product->supplyPriceDollar();

            if ($sale === null) {
                $missing[] = (int) $product->getKey();
            }

            if ($ignoreUnpriced && $sale === null) {
                continue;
            }

            if ($ignoreUnpriced && ! $ignoreMissingCost && $cost === null) {
                continue;
            }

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

            $lines[] = [
                'type' => $line['type'],
                'product' => $product,
                'quantity' => $quantity,
                'supply_price_dollar' => $cost,
                'sale_price_dollar' => $sale,
                'profit_margin' => $this->margin($cost, $sale),
            ];
        }

        $extraFees = $bundle->extra_fees !== null
            ? (float) $bundle->extra_fees
            : ($ignoreUnpriced ? 0.0 : null);

        $supplyPrice = $allCostKnown ? round($costTotal, 2) : null;
        $salePrice = $allSalePriced ? round($saleTotal, 2) : null;
        $bundlePrice = $allSalePriced && $extraFees !== null && ($ignoreMissingCost || $allCostKnown)
            ? round($saleTotal + ($saleTotal * ($extraFees / 100)), 2)
            : null;
        $margin = $allSalePriced && $allCostKnown && $saleTotal > 0
            ? round(($saleTotal - $costTotal) / $saleTotal * 100, 2)
            : null;
        $extraFeesAmount = $bundlePrice !== null && $salePrice !== null
            ? round($bundlePrice - $salePrice, 2)
            : null;

        return [
            'supply_price_dollar' => $supplyPrice,
            'sale_price_dollar' => $salePrice,
            'bundle_price_dollar' => $bundlePrice,
            'profit_margin' => $margin,
            'supply_price_rial' => ExchangeRate::dollarToRialValue($supplyPrice),
            'sale_price_rial' => ExchangeRate::dollarToRialValue($salePrice),
            'bundle_price_rial' => ExchangeRate::dollarToRialValue($bundlePrice),
            'extra_fees' => $extraFees,
            'extra_fees_amount_dollar' => $extraFeesAmount,
            'extra_fees_amount_rial' => ExchangeRate::dollarToRialValue($extraFeesAmount),
            'required_moq' => $this->requiredMoq($bundle, $resolver),
            'missing_product_ids' => array_values(array_unique($missing)),
            'lines' => $lines,
        ];
    }

    /**
     * Preview-only projection. Bypasses the completeness gate by summing only
     * the nodes that already have BOTH a supply and a sale price (with the
     * proposed sale override applied); a missing operation percent counts as 0.
     *
     * @param  array<int, float|null>  $salePriceOverrides  product_id => sale dollar
     * @return array{profit_margin: float, bundle_price_rial: float}
     */
    public function preview(Bundle $bundle, array $salePriceOverrides = []): array
    {
        $result = $this->simulate(
            $bundle,
            new BundleSelectionResolver,
            $salePriceOverrides,
            ignoreUnpriced: true,
        );

        return [
            'profit_margin' => $result['profit_margin'] ?? 0.0,
            'bundle_price_rial' => $result['bundle_price_rial'] ?? 0.0,
        ];
    }

    /**
     * Required minimum quantity: level_one base, raised to level_two when an
     * alternative is used and to level_three when custom design is requested.
     */
    public function requiredMoq(Bundle $bundle, BundleSelectionResolver $resolver): ?int
    {
        $moq = is_array($bundle->moq) ? $bundle->moq : [];

        $base = $moq['level_one'] ?? $bundle->minimum_order_quantity;
        $required = $base !== null ? (int) $base : null;

        if ($resolver->alternativeUsed($bundle) && isset($moq['level_two'])) {
            $required = max((int) ($required ?? 0), (int) $moq['level_two']);
        }

        if ($resolver->customDesignNeeded($bundle) && isset($moq['level_three'])) {
            $required = max((int) ($required ?? 0), (int) $moq['level_three']);
        }

        return $required;
    }

    /**
     * Base BOM rows (default products, any depth). Includes custom_design rows.
     *
     * @param  array<int, float|null>  $salePriceOverrides
     * @return array<int, array<string, mixed>>
     */
    public function baseNodes(Bundle $bundle, array $salePriceOverrides = []): array
    {
        $bomItems = $bundle->relationLoaded('bomItems')
            ? $bundle->bomItems
            : $bundle->bomItems()->with('product.parent')->get();

        $rows = [];

        foreach ($bomItems as $item) {
            if (! $item->product) {
                continue;
            }

            $rows[] = $this->nodeRow([
                'type' => 'bom',
                'id' => (int) $item->id,
                'parent_id' => $item->parent_id !== null ? (int) $item->parent_id : null,
                'product' => $item->product,
                'quantity' => (float) $item->quantity,
                'change_type' => $item->change_type,
                'is_custom_design' => $item->change_type === 'custom_design',
                'included_in_base_price' => true,
                'optional' => false,
                'key' => 'bom:'.$item->id,
            ], $salePriceOverrides);
        }

        return $rows;
    }

    /**
     * Optional branding rows.
     *
     * @param  array<int, float|null>  $salePriceOverrides
     * @return array<int, array<string, mixed>>
     */
    public function brandingNodes(Bundle $bundle, array $salePriceOverrides = []): array
    {
        $brandings = $bundle->relationLoaded('brandings')
            ? $bundle->brandings
            : $bundle->brandings()->with('product.parent')->get();

        $rows = [];

        foreach ($brandings as $branding) {
            if (! $branding->product) {
                continue;
            }

            $rows[] = $this->nodeRow([
                'type' => 'branding',
                'id' => (int) $branding->id,
                'parent_id' => null,
                'product' => $branding->product,
                'quantity' => 1.0,
                'change_type' => null,
                'is_custom_design' => false,
                'included_in_base_price' => false,
                'optional' => true,
                'key' => 'branding:'.$branding->id,
            ], $salePriceOverrides);
        }

        return $rows;
    }

    /**
     * Alternative options for `change_type = alternative` BOM rows.
     *
     * @param  array<int, float|null>  $salePriceOverrides
     * @return array<int, array<string, mixed>>
     */
    public function alternativeNodes(Bundle $bundle, array $salePriceOverrides = []): array
    {
        $bomItems = $bundle->relationLoaded('bomItems')
            ? $bundle->bomItems
            : $bundle->bomItems()->with('product.parent')->get();

        $rows = [];

        foreach ($bomItems as $item) {
            if ($item->change_type !== 'alternative') {
                continue;
            }

            $defaultProduct = $item->product;
            $defaultQuantity = (float) $item->quantity;
            $defaultSale = $defaultProduct ? $this->saleDollar($defaultProduct, $salePriceOverrides) : null;

            foreach ($item->alternatives ?? [] as $alternative) {
                $product = Product::with('parent')->find($alternative['product_id'] ?? null);

                if (! $product) {
                    continue;
                }

                $quantity = (float) ($alternative['quantity'] ?? $defaultQuantity);
                $sale = $this->saleDollar($product, $salePriceOverrides);
                $delta = ($sale !== null && $defaultSale !== null)
                    ? round(($sale * $quantity) - ($defaultSale * $defaultQuantity), 2)
                    : null;

                $rows[] = $this->nodeRow([
                    'type' => 'alternative',
                    'id' => (int) $item->id,
                    'parent_id' => $item->parent_id !== null ? (int) $item->parent_id : null,
                    'bom_item_id' => (int) $item->id,
                    'product' => $product,
                    'quantity' => $quantity,
                    'change_type' => 'alternative',
                    'is_custom_design' => false,
                    'included_in_base_price' => false,
                    'optional' => true,
                    'key' => 'alternative:'.$item->id.':'.$product->getKey(),
                    'price_delta_dollar' => $delta,
                    'price_delta_rial' => ExchangeRate::dollarToRialValue($delta),
                ], $salePriceOverrides);
            }
        }

        return $rows;
    }

    /**
     * Flat breakdown of every row: base BOM + brandings + alternatives.
     *
     * @param  array<int, float|null>  $salePriceOverrides
     * @return array<int, array<string, mixed>>
     */
    public function breakdown(Bundle $bundle, array $salePriceOverrides = []): array
    {
        return array_merge(
            $this->baseNodes($bundle, $salePriceOverrides),
            $this->brandingNodes($bundle, $salePriceOverrides),
            $this->alternativeNodes($bundle, $salePriceOverrides),
        );
    }

    /**
     * @param  array<string, mixed>  $node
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
            'bom_item_id' => $node['bom_item_id'] ?? null,
            'key' => $node['key'] ?? null,
            'product' => $product,
            'quantity' => $node['quantity'],
            'change_type' => $node['change_type'] ?? null,
            'is_custom_design' => (bool) ($node['is_custom_design'] ?? false),
            'included_in_base_price' => (bool) ($node['included_in_base_price'] ?? false),
            'optional' => (bool) ($node['optional'] ?? false),
            'badge' => $this->badge($node),
            'supply_price_dollar' => $cost,
            'sale_price_dollar' => $sale,
            'profit_margin' => $this->margin($cost, $sale),
            'supply_price_rial' => ExchangeRate::dollarToRialValue($cost),
            'sale_price_rial' => ExchangeRate::dollarToRialValue($sale),
            'price_delta_dollar' => $node['price_delta_dollar'] ?? null,
            'price_delta_rial' => $node['price_delta_rial'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function badge(array $node): ?string
    {
        if ($node['type'] === 'alternative') {
            return 'جایگزین';
        }

        if ($node['type'] === 'branding') {
            return 'برندینگ';
        }

        if (($node['change_type'] ?? null) === 'custom_design') {
            return 'طراحی اختصاصی';
        }

        return null;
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
