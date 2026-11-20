<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $products = DB::table('products')->get(['id', 'parent_id', 'unit_of_measure_id']);
        $byId = $products->keyBy('id');

        foreach ($products as $product) {
            if ($product->parent_id === null) {
                continue;
            }

            $parent = $byId->get($product->parent_id);
            $uom = $parent?->unit_of_measure_id;
            $guard = 0;

            while ($uom === null && $parent !== null && $parent->parent_id !== null && $guard < 10) {
                $parent = $byId->get($parent->parent_id);
                $uom = $parent?->unit_of_measure_id;
                $guard++;
            }

            if ($uom !== null && (int) $product->unit_of_measure_id !== (int) $uom) {
                DB::table('products')
                    ->where('id', $product->id)
                    ->update(['unit_of_measure_id' => $uom]);
            }
        }
    }

    public function down(): void
    {
        // Irreversible data backfill.
    }
};
