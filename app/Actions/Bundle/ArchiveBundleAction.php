<?php

namespace App\Actions\Bundle;

use App\Actions\Product\ArchiveProductAction;
use App\Models\Bundle;
use App\Models\Product;
use App\Support\BundleProductUsage;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

class ArchiveBundleAction
{
    public function execute(Bundle $bundle, bool $archive = true): Bundle
    {
        return DB::transaction(function () use ($bundle, $archive) {
            $bundle->update([
                'is_archived' => $archive,
            ]);

            if ($archive) {
                $actor = Notifier::actor();
                Notifier::toAdmins(
                    Notifier::activeAdmins(),
                    NotificationCatalog::bundleChanged($bundle, 'archived', $actor),
                    $actor,
                );
            }

            // Unarchiving a bundle also unarchives the products (and their
            // variations) it uses, so the bundle never stays active while its
            // products are archived.
            if (! $archive) {
                $productIds = (new BundleProductUsage)->usedProductIds($bundle);

                $rootIds = Product::query()
                    ->whereIn('id', $productIds)
                    ->get()
                    ->map(fn (Product $product) => $product->rootParent()?->getKey() ?? $product->getKey())
                    ->unique()
                    ->values();

                foreach (Product::whereIn('id', $rootIds)->get() as $root) {
                    (new ArchiveProductAction)->execute($root, false);
                }
            }

            return $bundle->fresh();
        });
    }
}
