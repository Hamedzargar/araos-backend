<?php

namespace App\Actions\Product;

use App\Models\Bundle;
use App\Models\Product;
use App\Support\BundleProductUsage;
use Illuminate\Support\Facades\DB;

class ArchiveProductAction
{
    public function execute(Product $product, bool $archive = true): Product
    {
        return DB::transaction(function () use ($product, $archive) {
            $product->update(['is_archived' => $archive]);

            // Variations follow their parent.
            Product::where('parent_id', $product->getKey())->update(['is_archived' => $archive]);

            // Archiving a product archives every bundle that uses it (BOM,
            // alternatives, or brandings). Unarchiving does not touch bundles.
            if ($archive) {
                $productIds = collect([$product->getKey()])
                    ->merge(Product::where('parent_id', $product->getKey())->pluck('id'))
                    ->all();

                $bundleIds = (new BundleProductUsage)->bundleIdsUsingProducts($productIds);

                if ($bundleIds !== []) {
                    Bundle::whereIn('id', $bundleIds)->get()->each->update(['is_archived' => true]);
                }
            }

            return $product->fresh();
        });
    }
}
