<?php

namespace App\Support;

use App\Models\Bundle;
use App\Models\BundleBomItem;
use App\Models\BundleBranding;
use Illuminate\Support\Facades\DB;

class BundleProductUsage
{
    /**
     * Every product id referenced by a bundle: BOM rows at any depth, each row's
     * alternatives, and brandings.
     *
     * @return array<int, int>
     */
    public function usedProductIds(Bundle $bundle): array
    {
        $ids = [];

        foreach (BundleBomItem::where('bundle_id', $bundle->getKey())->get() as $item) {
            $ids[] = (int) $item->product_id;

            foreach ($item->alternatives ?? [] as $alternative) {
                if (! empty($alternative['product_id'])) {
                    $ids[] = (int) $alternative['product_id'];
                }
            }
        }

        foreach (BundleBranding::where('bundle_id', $bundle->getKey())->pluck('product_id') as $id) {
            $ids[] = (int) $id;
        }

        return array_values(array_unique($ids));
    }

    /**
     * Distinct bundle ids that use the product as a price-affecting node:
     * BOM rows at any depth + brandings (alternatives excluded).
     *
     * @return array<int, int>
     */
    public function bundleIdsUsingProduct(int $productId): array
    {
        return BundleBomItem::query()
            ->where('product_id', $productId)
            ->pluck('bundle_id')
            ->merge(
                BundleBranding::query()
                    ->where('product_id', $productId)
                    ->pluck('bundle_id')
            )
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Is the product referenced by any bundle other than $exceptBundleId?
     * Considers BOM (any depth), alternatives and brandings.
     */
    public function isUsedElsewhere(int $productId, ?int $exceptBundleId = null): bool
    {
        $bomExists = BundleBomItem::query()
            ->where('product_id', $productId)
            ->when($exceptBundleId, fn ($q) => $q->where('bundle_id', '!=', $exceptBundleId))
            ->exists();

        if ($bomExists) {
            return true;
        }

        $hasAlternative = BundleBomItem::query()
            ->whereNotNull('alternatives')
            ->when($exceptBundleId, fn ($q) => $q->where('bundle_id', '!=', $exceptBundleId))
            ->get()
            ->contains(fn (BundleBomItem $item) => collect($item->alternatives ?? [])
                ->contains(fn ($alternative) => (int) ($alternative['product_id'] ?? 0) === $productId));

        if ($hasAlternative) {
            return true;
        }

        return BundleBranding::query()
            ->where('product_id', $productId)
            ->when($exceptBundleId, fn ($q) => $q->where('bundle_id', '!=', $exceptBundleId))
            ->exists();
    }

    /**
     * Distinct bundle count per product: BOM (any depth) + brandings.
     *
     * @param  array<int, int>  $productIds
     * @return array<int, int>
     */
    public function bundleCounts(array $productIds): array
    {
        if (empty($productIds)) {
            return [];
        }

        $rows = DB::table('bundle_bom_items')
            ->whereIn('product_id', $productIds)
            ->select('product_id', 'bundle_id')
            ->union(
                DB::table('bundle_brandings')
                    ->whereIn('product_id', $productIds)
                    ->select('product_id', 'bundle_id')
            )
            ->get();

        return $rows->groupBy('product_id')
            ->map(fn ($group) => $group->pluck('bundle_id')->unique()->count())
            ->all();
    }
}
