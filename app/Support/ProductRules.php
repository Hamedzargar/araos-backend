<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class ProductRules
{
    /**
     * A product id that must reference a variation (a product with a parent),
     * never a root product. Suppliers/BOM/brandings all link to variations.
     */
    public static function variation(): Exists
    {
        return Rule::exists('products', 'id')
            ->whereNotNull('parent_id')
            ->where(fn ($query) => $query->where('is_archived', false));
    }

    /**
     * A variation that is not brandable (BOM / alternatives).
     */
    public static function nonBrandableVariation(): Exists
    {
        return Rule::exists('products', 'id')
            ->whereNotNull('parent_id')
            ->where(fn ($query) => $query->where('is_archived', false))
            ->where(fn ($query) => $query->whereIn(
                'id',
                Product::query()->notBrandable()->where('is_archived', false)->pluck('id')->all(),
            ));
    }

    /**
     * A variation that is brandable (brandings).
     */
    public static function brandableVariation(): Exists
    {
        return Rule::exists('products', 'id')
            ->whereNotNull('parent_id')
            ->where(fn ($query) => $query->where('is_archived', false))
            ->where(fn ($query) => $query->whereIn(
                'id',
                Product::query()->brandable()->where('is_archived', false)->pluck('id')->all(),
            ));
    }
}
