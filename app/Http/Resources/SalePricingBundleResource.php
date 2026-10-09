<?php

namespace App\Http\Resources;

use App\Support\BundleProductUsage;
use App\Support\ExchangeRate;
use App\Support\JalaliDate;
use App\Support\Price;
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
                'toman' => Price::format($this->price),
            ],
            'sale_price' => [
                'dollar' => $this->sale_price_dollar !== null ? (float) $this->sale_price_dollar : null,
                'toman' => Price::format($this->sale_price),
            ],
            'profit_margin' => $this->profit_margin !== null ? (float) $this->profit_margin : null,
            'price_computed_at' => JalaliDate::toJalaliDateTime($this->price_computed_at),
            'products' => $this->whenLoaded('bomItems', fn () => $this->rootProducts()),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function rootProducts(): array
    {
        $items = $this->bomItems->whereNull('parent_id')->values();
        $counts = (new BundleProductUsage)->bundleCounts($items->pluck('product_id')->all());

        return $items
            ->map(function ($item) use ($counts) {
                $product = $item->product;
                $supplyDollar = $product?->supplyPriceDollar();
                $saleDollar = $product?->salePriceDollar();

                return [
                    'bom_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'inquiry_id' => $product?->latestInquiry?->getKey(),
                    'name' => $product?->displayName(),
                    'product' => $product ? array_merge(
                        (new ProductResource($product))->resolve(),
                        ['name' => $product->displayName()]
                    ) : null,
                    'quantity' => (float) $item->quantity,
                    'bundles_count' => $counts[$item->product_id] ?? 0,
                    'supply_price' => [
                        'dollar' => $supplyDollar,
                        'toman' => ExchangeRate::dollarToTomanValue($supplyDollar),
                    ],
                    'sale_price' => [
                        'dollar' => $saleDollar,
                        'toman' => ExchangeRate::dollarToTomanValue($saleDollar),
                    ],
                    'profit_margin' => $this->margin($supplyDollar, $saleDollar),
                ];
            })
            ->all();
    }

    protected function margin(?float $supply, ?float $sale): ?float
    {
        if ($supply === null || $supply <= 0 || $sale === null) {
            return null;
        }

        return round(($sale - $supply) / $supply * 100, 2);
    }
}
