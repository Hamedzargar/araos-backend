<?php

namespace App\Support;

use App\Models\Product;

/**
 * Checks each required product against its chosen supplier's available capacity.
 * A product with no configured cap is treated as unlimited.
 */
class SupplierCapacityChecker
{
    /**
     * @param  array<int, array{product_id: int, quantity: int}>  $materials
     * @return array<int, array{product_id: int, product_name: string, required: int, available: int}>
     */
    public function shortfalls(array $materials): array
    {
        $shortfalls = [];

        foreach ($materials as $material) {
            $product = Product::find($material['product_id']);

            if (! $product) {
                continue;
            }

            $capacity = $product->supplierCapacity();

            if ($capacity === null || $capacity['available'] === null) {
                continue;
            }

            if ($material['quantity'] > $capacity['available']) {
                $shortfalls[] = [
                    'product_id' => (int) $material['product_id'],
                    'product_name' => $product->displayName(),
                    'required' => (int) $material['quantity'],
                    'available' => (int) $capacity['available'],
                ];
            }
        }

        return $shortfalls;
    }
}
