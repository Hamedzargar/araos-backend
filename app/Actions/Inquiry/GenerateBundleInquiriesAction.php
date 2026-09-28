<?php

namespace App\Actions\Inquiry;

use App\Models\Bundle;
use App\Models\BundleBomItem;
use App\Models\Product;

class GenerateBundleInquiriesAction
{
    /**
     * After a bundle is created/updated, ensure every referenced variation has
     * an inquiry: all BOM tree nodes (any depth), their alternatives, and the
     * brandings (customizable products only).
     *
     * @return int Number of inquiries created.
     */
    public function execute(Bundle $bundle): int
    {
        $created = 0;

        foreach ($this->targetProductIds($bundle) as $productId) {
            $product = Product::find($productId);

            if (! $product) {
                continue;
            }

            $inquiry = (new GenerateBundleInquiryAction)->execute($product);

            if ($inquiry && $inquiry->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }

    /**
     * Unique variation ids referenced anywhere in the bundle.
     *
     * @return array<int, int>
     */
    protected function targetProductIds(Bundle $bundle): array
    {
        $ids = [];

        // Every BOM row (root, children, grandchildren...) and each row's alternatives.
        foreach (BundleBomItem::where('bundle_id', $bundle->getKey())->get() as $item) {
            $ids[] = $item->product_id;

            foreach ($item->alternatives ?? [] as $alternative) {
                if (! empty($alternative['product_id'])) {
                    $ids[] = (int) $alternative['product_id'];
                }
            }
        }

        // Brandings — only customizable variations.
        foreach ($bundle->brandings()->with('product.parent')->get() as $branding) {
            if ($branding->product?->resolveIsCustomizable()) {
                $ids[] = $branding->product_id;
            }
        }

        return array_values(array_unique($ids));
    }
}
