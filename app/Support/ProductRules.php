<?php

namespace App\Support;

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
        return Rule::exists('products', 'id')->whereNotNull('parent_id');
    }
}
