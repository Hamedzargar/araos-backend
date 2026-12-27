<?php

namespace App\Support;

use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;

/**
 * Single place that moves a supplier's held capacity for a product. Every
 * supply-order creation/release path goes through here so the pivot's
 * used_capacity stays consistent and the "available" figure shown to the
 * operation team is always correct.
 *
 * A missing pivot row is a no-op: the product is not connected to the supplier,
 * so there is no capacity to hold or release.
 */
class SupplierCapacityLedger
{
    public function hold(int $productId, ?int $supplierId, int $quantity): void
    {
        if ($supplierId === null || $quantity <= 0) {
            return;
        }

        $pivot = DB::table('product_supplier')
            ->where('product_id', $productId)
            ->where('supplier_id', $supplierId)
            ->first();

        DB::table('product_supplier')
            ->where('product_id', $productId)
            ->where('supplier_id', $supplierId)
            ->increment('used_capacity', $quantity);

        if ($pivot === null || $pivot->max_capacity === null) {
            return;
        }

        $before = (int) $pivot->used_capacity;
        $after = $before + $quantity;

        if ($before < (int) $pivot->max_capacity && $after >= (int) $pivot->max_capacity) {
            $supplier = Supplier::find($supplierId);

            if ($supplier) {
                $actor = Notifier::actor();

                Notifier::toAdmins(
                    Notifier::withPermission('supply.manager', 'supply.printed-manager'),
                    NotificationCatalog::supplierCapacityReached($supplier, Product::find($productId), $actor),
                    $actor,
                );
            }
        }
    }

    public function release(int $productId, ?int $supplierId, int $quantity): void
    {
        if ($supplierId === null || $quantity <= 0) {
            return;
        }

        DB::table('product_supplier')
            ->where('product_id', $productId)
            ->where('supplier_id', $supplierId)
            ->where('used_capacity', '>', 0)
            ->decrement('used_capacity', $quantity);
    }
}
