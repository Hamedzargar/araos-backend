<?php

namespace App\Http\Resources;

use App\Support\BundlePricingCalculator;
use App\Support\BundleProductUsage;
use App\Support\ExchangeRate;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalePricingBundleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'bundle_type' => $this->bundle_type?->value,
            'bundle_type_label' => $this->bundle_type?->label(),
            'is_active' => $this->is_active,
            'is_archived' => $this->is_archived,
            'is_sellable' => $this->is_sellable,
            'featured_image' => $this->getFirstMediaUrl('featured_image') ?: null,
            'description' => $this->sale_description,
            'site_description' => $this->site_description,
            'extra_fees' => $this->extra_fees !== null ? (float) $this->extra_fees : null,
            'supply_price' => [
                'dollar' => $this->supply_price_dollar !== null ? (float) $this->supply_price_dollar : null,
                'rial' => ExchangeRate::dollarToRialValue($this->supply_price_dollar),
            ],
            'sale_price' => [
                'dollar' => $this->sale_price_dollar !== null ? (float) $this->sale_price_dollar : null,
                'rial' => ExchangeRate::dollarToRialValue($this->sale_price_dollar),
            ],
            'bundle_price' => [
                'dollar' => $this->bundle_price_dollar !== null ? (float) $this->bundle_price_dollar : null,
                'rial' => ExchangeRate::dollarToRialValue($this->bundle_price_dollar),
            ],
            'profit_margin' => $this->profit_margin !== null ? (float) $this->profit_margin : null,
            'price_computed_at' => JalaliDate::toJalaliDateTime($this->price_computed_at),
            'nodes' => $this->nodes(),
            'brandings' => $this->brandings(),
            'alternatives' => $this->alternatives(),
        ];
    }

    /**
     * Base BOM rows (default products, including custom_design).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function nodes(): array
    {
        return $this->payloadFor((new BundlePricingCalculator)->baseNodes($this->resource));
    }

    /**
     * Optional branding add-ons.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function brandings(): array
    {
        return $this->payloadFor((new BundlePricingCalculator)->brandingNodes($this->resource));
    }

    /**
     * Alternative options for `change_type = alternative` BOM rows.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function alternatives(): array
    {
        return $this->payloadFor((new BundlePricingCalculator)->alternativeNodes($this->resource));
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function payloadFor(array $rows): array
    {
        $counts = (new BundleProductUsage)->bundleCounts(
            array_map(fn (array $node) => $node['product']->getKey(), $rows)
        );

        return array_map(fn (array $node) => [
            'key' => $node['key'],
            'type' => $node['type'],
            'id' => $node['id'],
            'parent_id' => $node['parent_id'],
            'bom_item_id' => $node['bom_item_id'],
            'product_id' => $node['product']->getKey(),
            'inquiry_id' => $node['product']->latestInquiry?->getKey(),
            'name' => $node['product']->displayName(),
            'quantity' => $node['quantity'],
            'change_type' => $node['change_type'],
            'is_custom_design' => $node['is_custom_design'],
            'included_in_base_price' => $node['included_in_base_price'],
            'optional' => $node['optional'],
            'badge' => $node['badge'],
            'bundles_count' => $counts[$node['product']->getKey()] ?? 0,
            'supply_price' => [
                'dollar' => $node['supply_price_dollar'],
                'rial' => $node['supply_price_rial'],
            ],
            'sale_price' => [
                'dollar' => $node['sale_price_dollar'],
                'rial' => $node['sale_price_rial'],
            ],
            'profit_margin' => $node['profit_margin'],
            'price_delta' => $node['price_delta_dollar'] !== null ? [
                'dollar' => $node['price_delta_dollar'],
                'rial' => $node['price_delta_rial'],
            ] : null,
        ], $rows);
    }
}
