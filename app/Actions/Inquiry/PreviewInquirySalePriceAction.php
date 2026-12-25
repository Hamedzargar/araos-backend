<?php

namespace App\Actions\Inquiry;

use App\Models\Bundle;
use App\Models\Inquiry;
use App\Support\BundlePricingCalculator;
use App\Support\BundleProductUsage;
use App\Support\BundleSelectionResolver;
use App\Support\ExchangeRate;

class PreviewInquirySalePriceAction
{
    /**
     * Read-only preview of how a proposed sale price affects every bundle that
     * uses the product — as a main BOM row, a branding, or an alternative.
     *
     * For brandings and alternatives the simulation includes that option so the
     * frontend sees the configured price if the option is used.
     *
     * @return array<int, array{bundle_id:int, bundle_name:string, role:string, usage_id:int, included_in_base_price:bool, current:array, after:array}>
     */
    public function execute(Inquiry $inquiry, float $rial): array
    {
        $dollar = ExchangeRate::rialToDollar($rial);
        $productId = (int) $inquiry->product_id;
        $calculator = new BundlePricingCalculator;
        $usages = (new BundleProductUsage)->usagesForProduct($productId);

        $rows = [];

        foreach ($usages as $usage) {
            $bundle = Bundle::find($usage['bundle_id']);

            if (! $bundle) {
                continue;
            }

            $resolver = match ($usage['role']) {
                'branding' => new BundleSelectionResolver([], [], [$usage['usage_id'] => true]),
                'alternative' => new BundleSelectionResolver([$usage['usage_id'] => $productId]),
                default => new BundleSelectionResolver,
            };

            $current = $calculator->simulate($bundle, $resolver, ignoreUnpriced: true);
            $after = $calculator->simulate($bundle, $resolver, [$productId => $dollar], ignoreUnpriced: true);

            $rows[] = [
                'bundle_id' => $bundle->id,
                'bundle_name' => $bundle->name,
                'role' => $usage['role'],
                'usage_id' => $usage['usage_id'],
                'included_in_base_price' => $usage['role'] === 'main',
                'current' => [
                    'profit_margin' => $current['profit_margin'] ?? 0.0,
                    'bundle_price_rial' => $current['bundle_price_rial'] ?? 0.0,
                ],
                'after' => [
                    'profit_margin' => $after['profit_margin'] ?? 0.0,
                    'bundle_price_rial' => $after['bundle_price_rial'] ?? 0.0,
                ],
            ];
        }

        return $rows;
    }
}
