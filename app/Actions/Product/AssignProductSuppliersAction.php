<?php

namespace App\Actions\Product;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

class AssignProductSuppliersAction
{
    /**
     * @param  array<int, array{id:int, is_primary?:bool, inquiries_enabled?:bool, supplier_sku?:string|null}>  $suppliers
     */
    public function execute(Product $product, array $suppliers): void
    {
        DB::transaction(function () use ($product, $suppliers) {
            $payload = [];

            $hasPrimary = collect($suppliers)->contains(fn ($s) => ! empty($s['is_primary']));

            foreach ($suppliers as $index => $supplier) {
                $supplierId = $supplier['id'] ?? $supplier;

                $isPrimary = (bool) ($supplier['is_primary'] ?? (! $hasPrimary && $index === 0));

                $payload[$supplierId] = [
                    'is_primary' => $isPrimary,
                    'inquiries_enabled' => $supplier['inquiries_enabled'] ?? true,
                    'supplier_sku' => $supplier['supplier_sku'] ?? null,
                ];
            }

            $product->suppliers()->sync($payload);
        });
    }
}
