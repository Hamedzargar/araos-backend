<?php

namespace App\Actions\Product;

use App\Models\Product;

class ArchiveProductAction
{
    public function execute(Product $product): Product
    {
        $product->update([
            'is_active' => false,
            'is_archived' => true,
        ]);

        // Propagate the state to any variation children.
        Product::where('parent_id', $product->getKey())->update([
            'is_active' => false,
            'is_archived' => true,
        ]);

        return $product->fresh();
    }
}
