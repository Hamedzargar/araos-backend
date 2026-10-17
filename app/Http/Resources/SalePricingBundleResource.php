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
                'toman' => ExchangeRate::dollarToTomanValue($this->supply_price_dollar),
            ],
            'sale_price' => [
                'dollar' => $this->sale_price_dollar !== null ? (float) $this->sale_price_dollar : null,
                'toman' => ExchangeRate::dollarToTomanValue($this->sale_price_dollar),
            ],
            'bundle_price' => [
                'dollar' => $this->bundle_price_dollar !== null ? (float) $this->bundle_price_dollar : null,
                'toman' => ExchangeRate::dollarToTomanValue($this->bundle_price_dollar),
            ],
            'profit_margin' => $this->profit_margin !== null ? (float) $this->profit_margin : null,
            'price_computed_at' => JalaliDate::toJalaliDateTime($this->price_computed_at),
            'nodes' => $this->nodes(),
        ];
    }

    /**
     * Flat list of every BOM node (any depth) + brandings, each with its own
     * supply/sale price and margin.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function nodes(): array
    {
        $rows = (new BundlePricingCalculator)->breakdown($this->resource);
        $counts = (new BundleProductUsage)->bundleCounts(
            array_map(fn (array $node) => $node['product']->getKey(), $rows)
        );

        return array_map(fn (array $node) => [
            'type' => $node['type'],
            'id' => $node['id'],
            'parent_id' => $node['parent_id'],
            'product_id' => $node['product']->getKey(),
            'inquiry_id' => $node['product']->latestInquiry?->getKey(),
            'name' => $node['product']->displayName(),
            'quantity' => $node['quantity'],
            'badge' => $node['badge'],
            'bundles_count' => $counts[$node['product']->getKey()] ?? 0,
            'supply_price' => [
                'dollar' => $node['supply_price_dollar'],
                'toman' => $node['supply_price_toman'],
            ],
            'sale_price' => [
                'dollar' => $node['sale_price_dollar'],
                'toman' => $node['sale_price_toman'],
            ],
            'profit_margin' => $node['profit_margin'],
        ], $rows);
    }
}
