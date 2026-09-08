<?php

namespace App\Actions\Bundle;

use App\Models\Bundle;
use App\Models\BundleBomItem;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class RecalculateBundleStockAction
{
    /**
     * A bundle is Out of Stock when any root BOM component is unavailable.
     * Stock lives in external warehouse tables; here we treat a component as
     * unavailable when it is inactive/archived or carries no valid price.
     */
    public function execute(Bundle $bundle): Bundle
    {
        return DB::transaction(function () use ($bundle) {
            $outOfStock = ! $this->rootBomIsAvailable($bundle);

            $bundle->update(['out_of_stock' => $outOfStock]);

            return $bundle->fresh();
        });
    }

    protected function rootBomIsAvailable(Bundle $bundle): bool
    {
        $available = true;

        $bundle->rootBomItems()->get()->each(function (BundleBomItem $item) use (&$available) {
            if (! $available) {
                return;
            }

            $product = $item->product;

            if (! $product) {
                $available = false;

                return;
            }

            $isProductAvailable = $product->is_active
                && ! $product->is_archived
                && $product->lowestValidPrice() !== null;

            if (! $isProductAvailable) {
                $available = false;
            }
        });

        return $available;
    }
}