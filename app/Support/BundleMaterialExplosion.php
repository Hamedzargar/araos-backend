<?php

namespace App\Support;

use App\Models\Bundle;

/**
 * Explodes a bundle into the products it needs, respecting the invoice item's
 * selections (chosen alternative, custom_design, needed brandings).
 */
class BundleMaterialExplosion
{
    /**
     * @return array<int, array{product_id: int, quantity: int}>
     */
    public function explode(Bundle $bundle, BundleSelectionResolver $resolver, int $quantity): array
    {
        $totals = [];

        foreach ($resolver->lines($bundle) as $line) {
            $productId = (int) $line['product']->getKey();
            $perUnit = (float) $line['quantity'];
            $totals[$productId] = ($totals[$productId] ?? 0) + (int) round($perUnit * $quantity);
        }

        return collect($totals)
            ->map(fn (int $qty, int $productId) => ['product_id' => $productId, 'quantity' => $qty])
            ->values()
            ->all();
    }
}
