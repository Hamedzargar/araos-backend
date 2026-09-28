<?php

namespace App\Actions\Supplier;

use App\Models\Supplier;

/**
 * Shared nested-resource sync logic for the supplier wizard payload
 * (work_areas, connected_goods, documents).
 */
trait SupplierSync
{
    /**
     * Replace the supplier's work areas from a list of taxonomy ids.
     */
    protected function syncWorkAreas(Supplier $supplier, array $workAreaIds): void
    {
        $supplier->workAreas()->sync($workAreaIds);
    }

    /**
     * Replace the supplier's connected goods (product_supplier pivot).
     */
    protected function syncConnectedGoods(Supplier $supplier, array $connectedGoods): void
    {
        $productIds = array_map(fn ($goods) => $goods['id'], $connectedGoods);

        $supplier->connectedGoods()->sync($productIds);
    }

    /**
     * Replace the supplier's documents.
     */
    protected function syncDocuments(Supplier $supplier, array $documents): void
    {
        $supplier->documents()->delete();

        foreach ($documents as $document) {
            $supplier->documents()->create([
                'kind' => $document['kind'],
                'media_id' => $document['media_id'],
                'file_name' => $document['file_name'] ?? null,
            ]);
        }
    }
}
