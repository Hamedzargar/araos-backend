<?php

namespace App\Actions\Product;

use App\Actions\Media\SyncProductMediaAction;
use App\Models\Product;
use App\Support\Slug;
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
                $data['slug'] = Slug::unique($data['slug'] ?: Str::slug($data['name'] ?? $product->name), 'products', 'slug', $product->id);
            }

            // If product_type not provided but this is a variation with parent, derive from parent
            if (empty($data['product_type']) && $product->parent_id && !$product->is_variation) {
                $parent = Product::find($product->parent_id);
                if ($parent && $parent->product_type) {
                    $data['product_type'] = $parent->product_type;
                }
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
