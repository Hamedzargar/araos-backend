<?php

namespace App\Actions\Product;

use App\Actions\Media\SyncProductMediaAction;
use App\Models\Product;
use App\Models\UnitOfMeasure;
use App\Support\Slug;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateProductAction
{
    /**
     * Product table columns (relations & media are handled separately).
     */
    protected const PRODUCT_COLUMNS = [
        'product_type',
        'name',
        'slug',
        'sku',
        'short_description',
        'long_description',
        'weight',
        'length',
        'width',
        'height',
        'parent_id',
        'color_id',
        'is_active',
        'is_archived',
        'is_customizable',
        'metadata',
        'last_price_updated_at',
        'expiration_date',
        'category_id',
        'brand_id',
        'unit_of_measure_id',
        // Printed specs
        'material',
        'material_uom_id',
        'has_fixed_size',
        'size_type',
        'box_length',
        'box_width',
        'box_height',
        // Additional info
        'storage_info',
        'has_expiration',
        'needs_serial',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Product
    {
        return DB::transaction(function () use ($data) {
            $parent = isset($data['parent_id']) ? Product::find($data['parent_id']) : null;

            // Variations inherit their unit of measure from the parent product;
            // root products default to Count (products live inside bundles).
            $data['unit_of_measure_id'] = $parent
                ? ($parent->resolvedValue('unit_of_measure_id') ?? UnitOfMeasure::COUNT_ID)
                : ($data['unit_of_measure_id'] ?? UnitOfMeasure::COUNT_ID);

            $data['slug'] = Slug::unique($data['slug'] ?? null ?: Str::slug($data['name']), 'products');
            $data['is_active'] = $data['is_active'] ?? true;
            $data['is_archived'] = $data['is_archived'] ?? false;
            $data['is_customizable'] = $data['is_customizable'] ?? false;

            // If product_type not provided but parent_id is, derive from parent
            if (empty($data['product_type']) && $parent && $parent->product_type) {
                $data['product_type'] = $parent->product_type;
            }

            // Default to 'general' if still not set
            $data['product_type'] = $data['product_type'] ?? 'general';

            $attributes = [];

            foreach (self::PRODUCT_COLUMNS as $column) {
                if (array_key_exists($column, $data)) {
                    $attributes[$column] = $data[$column];
                }
            }

            $product = Product::create($attributes);

            $this->syncRelations($product, $data);
            (new SyncProductMediaAction)->execute($product, $data);

            return $product->load(['category', 'brand', 'color', 'tags', 'badges', 'unitOfMeasure', 'suppliers']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function syncRelations(Product $product, array $data): void
    {
        if (isset($data['product_tag_ids'])) {
            $product->tags()->sync($data['product_tag_ids']);
        }

        if (isset($data['product_badge_ids'])) {
            $product->badges()->sync($data['product_badge_ids']);
        }
    }
}
