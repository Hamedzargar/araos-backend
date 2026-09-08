<?php

namespace App\Actions\Bundle;

use App\Models\Bundle;
use App\Models\BundleBranding;

class SyncBundleBrandingsAction
{
    /**
     * Replace-all: delete the bundle's brandings and insert the new set.
     *
     * @param  array<int, array<string, mixed>>  $brandings
     */
    public function execute(Bundle $bundle, array $brandings): void
    {
        $bundle->brandings()->delete();

        foreach ($brandings as $branding) {
            BundleBranding::create([
                'bundle_id' => $bundle->getKey(),
                'product_id' => $branding['product_id'],
                'width' => $branding['width'] ?? null,
                'height' => $branding['height'] ?? null,
                'mockup_media_id' => $branding['mockup_media_id'] ?? null,
                'description' => $branding['description'] ?? null,
            ]);
        }
    }
}