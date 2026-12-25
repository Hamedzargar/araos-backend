<?php

namespace App\Support;

use App\Models\Bundle;
use App\Models\BundleBomItem;
use App\Models\BundleBranding;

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

            if ($item->change_type !== 'alternative') {
                continue;
            }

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
     * Every place a product is used in a bundle: main BOM row, branding, or
     * alternative. `usage_id` is the BOM item id (main/alternative) or the
     * branding id.
     *
     * @return array<int, array{bundle_id: int, role: string, usage_id: int}>
     */
    public function usagesForProduct(int $productId): array
    {
        $usages = [];

        foreach (BundleBomItem::where('product_id', $productId)->get(['id', 'bundle_id']) as $item) {
            $usages[] = [
                'bundle_id' => (int) $item->bundle_id,
                'role' => 'main',
                'usage_id' => (int) $item->id,
            ];
        }

        foreach (BundleBranding::where('product_id', $productId)->get(['id', 'bundle_id']) as $branding) {
            $usages[] = [
                'bundle_id' => (int) $branding->bundle_id,
                'role' => 'branding',
                'usage_id' => (int) $branding->id,
            ];
        }

        foreach (BundleBomItem::where('change_type', 'alternative')->whereNotNull('alternatives')->get(['id', 'bundle_id', 'alternatives']) as $item) {
            foreach ($item->alternatives ?? [] as $alternative) {
                if ((int) ($alternative['product_id'] ?? 0) === $productId) {
                    $usages[] = [
                        'bundle_id' => (int) $item->bundle_id,
                        'role' => 'alternative',
                        'usage_id' => (int) $item->id,
                    ];

                    break;
                }
            }
        }

        return $usages;
    }

    /**
     * Distinct bundle ids that use the product as any price-affecting node:
     * BOM rows at any depth, brandings, or alternatives.
     *
     * @return array<int, int>
     */
    public function bundleIdsUsingProduct(int $productId): array
    {
        return array_values(array_unique(array_column($this->usagesForProduct($productId), 'bundle_id')));
    }

    /**
     * Distinct bundle ids that use any of the given products.
     *
     * @param  array<int, int>  $productIds
     * @return array<int, int>
     */
    public function bundleIdsUsingProducts(array $productIds): array
    {
        $ids = [];

        foreach ($productIds as $productId) {
            $ids = array_merge($ids, $this->bundleIdsUsingProduct((int) $productId));
        }

        return array_values(array_unique($ids));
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
            ->where('change_type', 'alternative')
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
     * Distinct bundle count per product: BOM (any depth) + brandings + alternatives.
     *
     * @param  array<int, int>  $productIds
     * @return array<int, int>
     */
    public function bundleCounts(array $productIds): array
    {
        $counts = [];

        foreach (array_unique($productIds) as $productId) {
            $counts[(int) $productId] = count($this->bundleIdsUsingProduct((int) $productId));
        }

        return $counts;
    }
}
