<?php

namespace App\Actions\Product;

use App\Actions\Media\SyncProductMediaAction;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UpdateProductAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data) {
            if (isset($data['slug'])) {
                $data['slug'] = $data['slug'] ?: Str::slug($data['name'] ?? $product->name);
            }

            $product->update($data);

            if (isset($data['product_tag_ids'])) {
                $product->tags()->sync($data['product_tag_ids']);
            }

            if (isset($data['product_badge_ids'])) {
                $product->badges()->sync($data['product_badge_ids']);
            }

            if (isset($data['suppliers'])) {
                (new AssignProductSuppliersAction)->execute($product, $data['suppliers']);
            }

            (new SyncProductMediaAction)->execute($product, $data);

            return $product->load(['category', 'brand', 'tags', 'badges', 'unitOfMeasure', 'suppliers']);
        });
    }
}
