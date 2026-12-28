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
        'product_sepidar_code',
        'short_description',
        'long_description',
        'weight',
        'length',
        'width',
        'height',
        'parent_id',
        'color_id',
        'is_archived',
        'is_brandable',
        'metadata',
        'last_price_updated_at',
        'expiration_date',
        'category_id',
        'brand_id',
        'unit_of_measure_id',
        'warehouse_id',
        // Printed specs
        'material',
        'has_fixed_size',
        'size_type',
        'box_length',
        'box_width',
        'box_height',
        // Additional info
        'storage_info',
        'has_expiration',
        'needs_serial',
        'created_by',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Product
    {
        return DB::transaction(function () use ($data) {
            $variations = $data['variations'] ?? [];
            unset($data['variations']);

            $data['created_by'] = auth('admin-api')->id();

            $product = $this->createOne($data);

            foreach ($variations as $variation) {
                $this->createOne($variation + [
                    'parent_id' => $product->getKey(),
                    'product_type' => $product->product_type?->value,
                    'is_brandable' => $product->is_brandable,
                ]);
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
     * @param  array<string, mixed>  $data
     */
    protected function createOne(array $data): Product
    {
        $parent = isset($data['parent_id']) ? Product::find($data['parent_id']) : null;

        // Category is product-scoped: variations never store their own.
        if ($parent) {
            unset($data['category_id']);
            $data['brand_id'] = $data['brand_id'] ?? $parent->brand_id;
            $data['is_brandable'] = $data['is_brandable'] ?? $parent->is_brandable;
            $data['warehouse_id'] = $data['warehouse_id'] ?? $parent->warehouse_id;
        }

        // Variations inherit their unit of measure from the parent product;
        // root products default to Count (products live inside bundles).
        $data['unit_of_measure_id'] = $parent
            ? ($parent->resolvedValue('unit_of_measure_id') ?? UnitOfMeasure::COUNT_ID)
            : ($data['unit_of_measure_id'] ?? UnitOfMeasure::COUNT_ID);

        $data['slug'] = Slug::unique($data['slug'] ?? null ?: Str::slug($data['name']), 'products');
        $data['is_archived'] = $data['is_archived'] ?? false;
        $data['is_brandable'] = $data['is_brandable'] ?? false;

        if (empty($data['has_expiration'])) {
            $data['expiration_date'] = null;
        }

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

        // SKU is always auto-generated from the product ids.
        $product->update(['sku' => $product->generateSku()]);

        (new SyncProductMediaAction)->execute($product, $data);

        return $product;
    }
}
