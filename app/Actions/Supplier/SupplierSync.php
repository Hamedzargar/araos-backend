<?php

namespace App\Actions\Supplier;

use App\Models\Supplier;
use App\Models\SupplierWorkArea;

/**
 * Shared nested-resource sync logic for the supplier wizard payload
 * (work_areas, connected_goods, documents).
 */
trait SupplierSync
{
    /**
     * Replace the supplier's work areas. Items with an id attach the existing
     * taxonomy entry; items without an id create a new suggested area first.
     */
    protected function syncWorkAreas(Supplier $supplier, array $workAreas): void
    {
        $areaIds = [];

        foreach ($workAreas as $area) {
            $workArea = $area['id'] ?? null
                ? SupplierWorkArea::findOrFail($area['id'])
                : SupplierWorkArea::create([
                    'name' => $area['name'],
                    'description' => $area['description'] ?? null,
                    'main_areas' => $area['main_areas'] ?? [],
                    'sub_areas' => $area['sub_areas'] ?? [],
                ]);

            $areaIds[] = $workArea->id;
        }

        $supplier->workAreas()->sync($areaIds);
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