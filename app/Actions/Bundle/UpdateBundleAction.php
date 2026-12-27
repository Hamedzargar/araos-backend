<?php

namespace App\Actions\Bundle;

use App\Actions\Inquiry\DisableUnusedProductInquiriesAction;
use App\Actions\Inquiry\GenerateBundleInquiriesAction;
use App\Actions\Media\SyncBundleMediaAction;
use App\Models\Bundle;
use App\Support\BundleProductUsage;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\Slug;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UpdateBundleAction
{
    /**
     * Bundle table columns (relations, media & BOM are handled separately).
     */
    protected const BUNDLE_COLUMNS = [
        'name',
        'slug',
        'bundle_sepidar_code',
        'short_description',
        'long_description',
        'bundle_type',
        'site_description',
        'sale_description',
        'brief_description',
        'moq',
        'minimum_order_quantity',
        'unit_packing_time_min',
        'price',
        'price_computed_at',
        'bundle_category_id',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Bundle $bundle, array $data): Bundle
    {
        return DB::transaction(function () use ($bundle, $data) {
            if (isset($data['slug'])) {
                $data['slug'] = Slug::unique($data['slug'] ?: Str::slug($data['name'] ?? $bundle->name), 'bundles', 'slug', $bundle->id);
            }

            // سطح ۱ — سفارش پایه always equals حداقل مقدار سفارش (MOQ).
            if (isset($data['moq']) && is_array($data['moq'])) {
                $data['moq']['level_one'] = $data['minimum_order_quantity'] ?? $bundle->minimum_order_quantity ?? ($data['moq']['level_one'] ?? null);
            }

            $attributes = array_intersect_key($data, array_flip(self::BUNDLE_COLUMNS));

            $bundle->update($attributes);

            if (isset($data['bundle_tag_ids'])) {
                $bundle->tags()->sync($data['bundle_tag_ids']);
            }

            if (isset($data['bundle_badge_ids'])) {
                $bundle->badges()->sync($data['bundle_badge_ids']);
            }

            (new SyncBundleMediaAction)->execute($bundle, $data);

            $usage = new BundleProductUsage;
            $oldProductIds = $usage->usedProductIds($bundle);

            if (isset($data['bom'])) {
                (new SyncBundleBomAction)->execute($bundle, $data['bom']);
            }

            if (isset($data['brandings'])) {
                (new SyncBundleBrandingsAction)->execute($bundle, $data['brandings']);
            }

            (new RecalculateBundlePriceAction)->execute($bundle);

            // New/changed BOM or branding products get a supply inquiry.
            if (isset($data['bom']) || isset($data['brandings'])) {
                (new GenerateBundleInquiriesAction)->execute($bundle);

                // Removed products lose their inquiry unless used by another bundle.
                $newProductIds = $usage->usedProductIds($bundle);
                (new DisableUnusedProductInquiriesAction)->execute(
                    array_diff($oldProductIds, $newProductIds),
                    $bundle->getKey()
                );
            }

            $actor = Notifier::actor();
            Notifier::toAdmins(
                Notifier::activeAdmins(),
                NotificationCatalog::bundleChanged($bundle, 'updated', $actor),
                $actor,
            );

            return $bundle->load(['bundleCategory', 'tags', 'badges', 'bomItems', 'brandings']);
        });
    }
}
