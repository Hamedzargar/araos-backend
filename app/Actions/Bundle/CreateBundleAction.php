<?php

namespace App\Actions\Bundle;

use App\Actions\Inquiry\GenerateBundleInquiriesAction;
use App\Actions\Media\SyncBundleMediaAction;
use App\Models\Bundle;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\Slug;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateBundleAction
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
        'is_archived',
        'minimum_order_quantity',
        'unit_packing_time_min',
        'price',
        'price_computed_at',
        'bundle_category_id',
        'created_by',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Bundle
    {
        return DB::transaction(function () use ($data) {
            $data['slug'] = Slug::unique($data['slug'] ?? null ?: Str::slug($data['name']), 'bundles');
            $data['is_archived'] = $data['is_archived'] ?? false;
            $data['minimum_order_quantity'] = $data['minimum_order_quantity'] ?? 1;
            $data['bundle_type'] = $data['bundle_type'] ?? 'odm';
            $data['created_by'] = auth('admin-api')->id();

            // سطح ۱ — سفارش پایه always equals حداقل مقدار سفارش (MOQ).
            if (isset($data['moq']) && is_array($data['moq'])) {
                $data['moq']['level_one'] = $data['minimum_order_quantity'];
            }

            $isLayer = ($data['name'] ?? null) === 'Layer' || ($data['is_layer'] ?? false);

            $attributes = array_intersect_key($data, array_flip(self::BUNDLE_COLUMNS));

            $bundle = Bundle::create($attributes);

            if ($isLayer) {
                $bundle->update(['name' => 'Layer '.$bundle->id]);
            }

            if (isset($data['bundle_tag_ids'])) {
                $bundle->tags()->sync($data['bundle_tag_ids']);
            }

            if (isset($data['bundle_badge_ids'])) {
                $bundle->badges()->sync($data['bundle_badge_ids']);
            }

            (new SyncBundleMediaAction)->execute($bundle, $data);

            if (isset($data['bom'])) {
                (new SyncBundleBomAction)->execute($bundle, $data['bom']);
            }

            if (isset($data['brandings'])) {
                (new SyncBundleBrandingsAction)->execute($bundle, $data['brandings']);
            }

            (new RecalculateBundlePriceAction)->execute($bundle);

            // Every product in the bundle gets a supply inquiry (supplier_assignment).
            (new GenerateBundleInquiriesAction)->execute($bundle);

            $actor = Notifier::actor();
            Notifier::toAdmins(
                Notifier::activeAdmins(),
                NotificationCatalog::bundleChanged($bundle, 'created', $actor),
                $actor,
            );

            return $bundle->load(['bundleCategory', 'tags', 'badges', 'bomItems', 'brandings']);
        });
    }
}
