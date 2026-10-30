<?php

namespace Database\Seeders;

use App\Actions\Bundle\CreateBundleAction;
use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Models\Bundle;
use App\Models\BundleBadge;
use App\Models\BundleCategory;
use App\Models\BundleTag;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;

class BundleSeeder extends Seeder
{
    public function run(): void
    {
        // Idempotent: skip when bundles already exist.
        if (Bundle::where('slug', 'sample-bundle')->exists()) {
            return;
        }

        $variations = Product::whereIn('slug', [
            'sample-product-red',
            'sample-branding-product-blue',
            'sample-general-product-green',
            'sample-printed-mug-black',
            'sample-tote-bag-yellow',
            'sample-notebook-purple',
        ])->get()->keyBy('slug');

        // Bundle BOM/brandings must reference variations, keyed here by their parent slug.
        $products = collect([
            'sample-product' => $variations->get('sample-product-red'),
            'sample-branding-product' => $variations->get('sample-branding-product-blue'),
            'sample-general-product' => $variations->get('sample-general-product-green'),
            'sample-printed-mug' => $variations->get('sample-printed-mug-black'),
            'sample-tote-bag' => $variations->get('sample-tote-bag-yellow'),
            'sample-notebook' => $variations->get('sample-notebook-purple'),
        ]);

        $category = Category::where('slug', 'printing')->first();
        $bundleCategory = BundleCategory::where('slug', 'promotional-packages')->first();
        $tag1 = BundleTag::where('name', 'پرفروش')->first();
        $tag2 = BundleTag::where('name', 'ویژه')->first();
        $tag3 = BundleTag::where('name', 'جدید')->first();
        $badge = BundleBadge::where('name', 'پرفروش')->first();

        if ($products->count() < 6 || ! $category || ! $bundleCategory) {
            return;
        }

        // ------------------------------------------------------------------
        // Bundle 1: ODM, active, 3-level BOM tree, brandings, moq, tags/badges/fees
        // ------------------------------------------------------------------
        $odmBundle = (new CreateBundleAction)->execute([
            'name' => 'نمونه باندل ODM',
            'slug' => 'sample-bundle',
            'bundle_type' => 'odm',
            'site_description' => 'توضیحات سایت برای باندل نمونه ODM',
            'sale_description' => 'توضیحات فروش برای باندل نمونه',
            'brief_description' => 'باندل نمونه با درخت سه‌سطحی',
            'moq' => ['level_one' => 10, 'level_two' => 50, 'level_three' => 100],
            'is_active' => true,
            'is_archived' => false,
            'minimum_order_quantity' => 1,
            'unit_packing_time_min' => 30,
            'category_id' => $category->getKey(),
            'bundle_category_id' => $bundleCategory->getKey(),
            'bundle_tag_ids' => [$tag1?->getKey(), $tag2?->getKey()],
            'bundle_badge_ids' => [$badge?->getKey()],
            'bom' => [
                [
                    'product_id' => $products['sample-product']->getKey(),
                    'quantity' => 2,
                    'check_mode' => 'mandatory',
                    'is_changeable' => false,
                    'change_type' => null,
                    'alternatives' => null,
                    'children' => [
                        [
                            'product_id' => $products['sample-branding-product']->getKey(),
                            'quantity' => 1,
                            'check_mode' => 'normal',
                            'is_changeable' => true,
                            'change_type' => 'alternative',
                            'alternatives' => [[
                                'product_id' => $products['sample-printed-mug']->getKey(),
                                'quantity' => 1,
                            ]],
                            'children' => [
                                [
                                    'product_id' => $products['sample-printed-mug']->getKey(),
                                    'quantity' => 1,
                                    'check_mode' => 'normal',
                                    'is_changeable' => true,
                                    'change_type' => 'custom_design',
                                    'alternatives' => null,
                                    'children' => [],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'product_id' => $products['sample-general-product']->getKey(),
                    'quantity' => 1,
                    'check_mode' => 'normal',
                    'is_changeable' => true,
                    'change_type' => null,
                    'alternatives' => null,
                    'children' => [],
                ],
            ],
            'brandings' => [
                [
                    'product_id' => $products['sample-product']->getKey(),
                    'width' => 20,
                    'height' => 10,
                    'mockup_media_id' => null,
                    'description' => 'لوگو روی جعبه',
                ],
                [
                    'product_id' => $products['sample-branding-product']->getKey(),
                    'width' => 15,
                    'height' => 5,
                    'mockup_media_id' => null,
                    'description' => 'لوگو روی محصول',
                ],
            ],
        ]);

        $this->completeOperations($odmBundle, assembleTime: 90, extraFees: 10);

        // ------------------------------------------------------------------
        // Bundle 2: OEM, active, simple BOM, moq, tag
        // ------------------------------------------------------------------
        $oemBundle = (new CreateBundleAction)->execute([
            'name' => 'نمونه باندل OEM',
            'slug' => 'sample-bundle-oem',
            'bundle_type' => 'oem',
            'site_description' => 'توضیحات سایت برای باندل OEM',
            'sale_description' => 'توضیحات فروش برای باندل OEM',
            'brief_description' => 'باندل نمونه OEM',
            'moq' => ['level_one' => 25, 'level_two' => 100, 'level_three' => 250],
            'is_active' => true,
            'is_archived' => false,
            'minimum_order_quantity' => 5,
            'unit_packing_time_min' => 45,
            'category_id' => $category->getKey(),
            'bundle_category_id' => $bundleCategory->getKey(),
            'bundle_tag_ids' => [$tag3?->getKey()],
            'bom' => [
                [
                    'product_id' => $products['sample-tote-bag']->getKey(),
                    'quantity' => 1,
                    'check_mode' => 'mandatory',
                    'is_changeable' => false,
                    'change_type' => null,
                    'alternatives' => null,
                    'children' => [
                        [
                            'product_id' => $products['sample-notebook']->getKey(),
                            'quantity' => 1,
                            'check_mode' => 'normal',
                            'is_changeable' => true,
                            'change_type' => 'alternative',
                            'alternatives' => [[
                                'product_id' => $products['sample-general-product']->getKey(),
                                'quantity' => 1,
                            ]],
                            'children' => [],
                        ],
                    ],
                ],
                [
                    'product_id' => $products['sample-printed-mug']->getKey(),
                    'quantity' => 2,
                    'check_mode' => 'normal',
                    'is_changeable' => true,
                    'change_type' => 'custom_design',
                    'alternatives' => null,
                    'children' => [],
                ],
            ],
            'brandings' => [
                [
                    'product_id' => $products['sample-tote-bag']->getKey(),
                    'width' => 20,
                    'height' => 15,
                    'mockup_media_id' => null,
                    'description' => 'چاپ روی ساک',
                ],
                [
                    'product_id' => $products['sample-printed-mug']->getKey(),
                    'width' => 8,
                    'height' => 8,
                    'mockup_media_id' => null,
                    'description' => 'لوگو روی ماگ',
                ],
            ],
        ]);

        $this->completeOperations($oemBundle, assembleTime: 120, extraFees: 12);

        // ------------------------------------------------------------------
        // Bundle 3: archived (tests ?archived=true filter)
        // ------------------------------------------------------------------
        (new CreateBundleAction)->execute([
            'name' => 'باندل بایگانی‌شده',
            'slug' => 'sample-bundle-archived',
            'bundle_type' => 'odm',
            'site_description' => 'باندل بایگانی‌شده برای تست',
            'sale_description' => null,
            'brief_description' => 'باندل بایگانی‌شده',
            'moq' => null,
            'is_active' => false,
            'is_archived' => true,
            'minimum_order_quantity' => 1,
            'unit_packing_time_min' => null,
            'category_id' => $category->getKey(),
            'bundle_category_id' => $bundleCategory->getKey(),
            'bom' => [
                [
                    'product_id' => $products['sample-general-product']->getKey(),
                    'quantity' => 1,
                    'check_mode' => 'normal',
                    'is_changeable' => true,
                    'change_type' => null,
                    'alternatives' => null,
                    'children' => [],
                ],
            ],
        ]);
    }

    /**
     * Complete the operation step so the bundle becomes sellable: the pricing
     * calculator requires assemble_time + extra_fees, then recalculates the
     * bundle price and the is_sellable flag.
     */
    protected function completeOperations(Bundle $bundle, int $assembleTime, float $extraFees): void
    {
        $bundle->update([
            'assemble_time' => $assembleTime,
            'extra_fees' => $extraFees,
        ]);

        (new RecalculateBundlePriceAction)->execute($bundle);
    }
}
