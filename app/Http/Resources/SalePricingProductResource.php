<?php

namespace App\Http\Resources;

use App\Support\ExchangeRate;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalePricingProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $product = $this->product;
        $supplyDollar = $product?->supplyPriceDollar();
        $saleDollar = $this->sale_price_dollar !== null ? (float) $this->sale_price_dollar : null;

        return [
            'inquiry_id' => $this->id,
            'product_id' => $this->product_id,
            'name' => $product?->displayName(),
            'product' => $product ? array_merge(
                (new ProductResource($product))->resolve(),
                ['name' => $product->displayName()]
            ) : null,
            'supply_price' => [
                'dollar' => $supplyDollar,
                'toman' => ExchangeRate::dollarToTomanValue($supplyDollar),
            ],
            'sale_price' => [
                'dollar' => $saleDollar,
                'toman' => ExchangeRate::dollarToTomanValue($saleDollar),
            ],
            'has_sale_price' => $saleDollar !== null,
            'profit_margin' => $this->margin($supplyDollar, $saleDollar),
            'bundles_count' => (int) ($this->bundles_count ?? 0),
            'need_sale_review' => (bool) $this->need_sale_review,
            'updated_at' => JalaliDate::toJalaliDateTime($this->updated_at),
        ];
    }

    protected function margin(?float $supply, ?float $sale): ?float
    {
        if ($supply === null || $supply <= 0 || $sale === null) {
            return null;
        }

        return round(($sale - $supply) / $supply * 100, 2);
    }
}
