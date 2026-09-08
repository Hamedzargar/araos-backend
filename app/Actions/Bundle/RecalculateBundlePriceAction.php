<?php

namespace App\Actions\Bundle;

use App\Models\Bundle;
use App\Models\BundleBomItem;
use App\Models\BundlePriceHistory;
use App\Models\ExtraFee;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class RecalculateBundlePriceAction
{
    public function execute(Bundle $bundle): Bundle
    {
        return DB::transaction(function () use ($bundle) {
            $nodeTotal = $this->sumRootBomItems($bundle);
            $feeTotal = $this->sumFees($bundle, $nodeTotal);

            $price = round($nodeTotal + $feeTotal, 2);

            $bundle->update([
                'price' => $price,
                'price_computed_at' => now(),
            ]);

            $this->snapshot($bundle, $price, $nodeTotal);

            (new RecalculateBundleStockAction)->execute($bundle);

            return $bundle->fresh();
        });
    }

    /**
     * Sum the prices of the root BOM items (quantity × product price).
     */
    protected function sumRootBomItems(Bundle $bundle): float
    {
        $total = 0.0;

        $bundle->rootBomItems()->get()->each(function (BundleBomItem $item) use (&$total) {
            $product = $item->product;

            if (! $product) {
                return;
            }

            $total += (float) ($this->productPriceForBundle($product) ?? 0) * (float) $item->quantity;
        });

        return $total;
    }

    /**
     * Bundle price is aligned with the product's Primary Supplier.
     */
    protected function productPriceForBundle(Product $product): ?float
    {
        $primary = $product->primarySupplier()->first();

        if ($primary && $primary->pivot->last_quoted_price !== null) {
            return (float) $primary->pivot->last_quoted_price;
        }

        return $product->lowestValidPrice();
    }

    /**
     * Extra fees attach to the entire bundle (flat or percentage of node subtotal).
     */
    protected function sumFees(Bundle $bundle, float $nodeTotal): float
    {
        $total = 0.0;

        $bundle->extraFees()
            ->where('extra_fees.is_active', true)
            ->get()
            ->each(function (ExtraFee $fee) use (&$total, $nodeTotal) {
                if ($fee->type->value === 'flat') {
                    $total += (float) $fee->value;
                } else {
                    $total += $nodeTotal * ((float) $fee->value / 100);
                }
            });

        return $total;
    }

    protected function snapshot(Bundle $bundle, float $price, float $nodeTotal): void
    {
        $snapshot = [
            'node_total' => $nodeTotal,
            'fee_total' => round($price - $nodeTotal, 2),
            'bom' => $bundle->rootBomItems()->get()->map(fn (BundleBomItem $item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'quantity' => $item->quantity,
                'check_mode' => $item->check_mode,
            ])->all(),
        ];

        BundlePriceHistory::create([
            'bundle_id' => $bundle->getKey(),
            'price' => $price,
            'snapshot' => $snapshot,
            'reason' => 'recalculation',
        ]);
    }
}