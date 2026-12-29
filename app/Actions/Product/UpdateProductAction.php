<?php

namespace App\Actions\Product;

use App\Actions\Media\SyncProductMediaAction;
use App\Models\Product;
use App\Models\UnitOfMeasure;
use App\Support\Slug;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UpdateProductAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data) {
            $variations = $data['variations'] ?? null;
            unset($data['variations']);

            if (isset($data['slug'])) {
                $data['slug'] = Slug::unique($data['slug'] ?: Str::slug($data['name'] ?? $product->name), 'products', 'slug', $product->id);
            }

            if (array_key_exists('has_expiration', $data) && ! $data['has_expiration']) {
                $data['expiration_date'] = null;
            }

            $parentId = $data['parent_id'] ?? $product->parent_id;

            if ($parentId !== null) {
                $parent = Product::find($parentId);

                if ($parent) {
                    $data['unit_of_measure_id'] = $parent->resolvedValue('unit_of_measure_id') ?? UnitOfMeasure::COUNT_ID;
                    $data['brand_id'] = $data['brand_id'] ?? $parent->brand_id;
                    $data['is_brandable'] = $data['is_brandable'] ?? $parent->is_brandable;
                }

                // Category is product-scoped: variations never store their own.
                unset($data['category_id']);
            }

            $product->update($data);

            // Variations inherit the parent's unit of measure. When the parent's
            // UoM changes, cascade it so product-options and quotes stay correct.
            if ($product->parent_id === null && array_key_exists('unit_of_measure_id', $data)) {
                $product->variations()->update([
                    'unit_of_measure_id' => $product->unit_of_measure_id,
                ]);
            }

            // Variations inherit the parent's default (depot) warehouse.
            if ($product->parent_id === null && array_key_exists('warehouse_id', $data)) {
                $product->variations()->update([
                    'warehouse_id' => $product->warehouse_id,
                ]);
            }

            // SKU is always auto-generated from the product ids.
            $product->update(['sku' => $product->generateSku()]);

            (new SyncProductMediaAction)->execute($product, $data);

            if ($variations !== null) {
                $this->syncVariations($product, $variations);
            }

            return $product->load([
                'category',
                'brand',
                'color',
                'unitOfMeasure',
                'warehouse',
                'suppliers',
                'variations.color',
            ]);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $variations
     */
    protected function syncVariations(Product $product, array $variations): void
    {
        $keepIds = [];

        foreach ($variations as $variation) {
            $id = $variation['id'] ?? null;

            $attributes = [
                'name' => $variation['name'],
                'color_id' => $variation['color_id'] ?? null,
            ];

            if ($id) {
                $existing = $product->variations()->whereNull('deleted_at')->whereKey($id)->first();

                if ($existing) {
                    $existing->update($attributes);
                    $keepIds[] = $existing->getKey();

                    continue;
                }
            }

            $created = (new CreateProductAction)->execute($attributes + [
                'parent_id' => $product->getKey(),
                'product_type' => $product->product_type?->value,
                'is_brandable' => $product->is_brandable,
            ]);

            $keepIds[] = $created->getKey();
        }

        $removed = $product->variations()->whereNull('deleted_at')->whereNotIn('id', $keepIds ?: [0])->get();

        foreach ($removed as $variation) {
            if ($variation->bomItems()->exists() || $variation->brandings()->exists()) {
                throw ValidationException::withMessages([
                    'variations' => "Variation [{$variation->name}] is used in a bundle and cannot be removed.",
                ]);
            }

            $variation->delete();
        }
    }
}
