<?php

namespace App\Actions\Bundle;

use App\Models\Bundle;
use App\Models\BundleBomItem;

class SyncBundleBomAction
{
    /**
     * Replace-all: delete the bundle's BOM rows and insert the tree.
     *
     * @param  array<int, array<string, mixed>>  $bom
     */
    public function execute(Bundle $bundle, array $bom): void
    {
        $bundle->bomItems()->delete();

        foreach ($bom as $item) {
            $this->createItem($bundle, $item, null);
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function createItem(Bundle $bundle, array $item, ?int $parentId): void
    {
        $row = BundleBomItem::create([
            'bundle_id' => $bundle->getKey(),
            'product_id' => $item['product_id'],
            'parent_id' => $parentId,
            'quantity' => $item['quantity'] ?? 1,
            'check_mode' => $item['check_mode'] ?? 'normal',
            'is_changeable' => $item['is_changeable'] ?? true,
            'change_type' => $item['change_type'] ?? null,
            'alternatives' => $item['alternatives'] ?? null,
        ]);

        foreach ($item['children'] ?? [] as $child) {
            $this->createItem($bundle, $child, $row->getKey());
        }
    }
}