<?php

namespace Database\Seeders;

use App\Actions\Bundle\CreateBundleAction;
use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Models\Bundle;
use App\Models\BundleBadge;
use App\Models\BundleCategory;
use App\Models\BundleTag;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class BundleSeeder extends Seeder
{
    public function run(): void
    {
        if (Bundle::where('slug', 'mohana')->exists()) {
            return;
        }

        $variations = Product::whereIn('slug', [
            'plaque-zard',
            'keychain-khakestari',
            'medal-zard',
            'banderole-ghermez',
            'label-abi',
            'business-card-sefid',
            'postcard-zard',
            'photo-frame-sefid',
            'ceramic-pot-sefid',
            'decorative-statue-khakestari',
            'paper-cup-sefid',
            'paper-plate-sefid',
            'paper-napkin-sefid',
            'cardboard-box-khakestari',
            'fluke-narenji',
            'hardbox-meshki',
            'envelope-sefid',
        ])->get()->keyBy('slug');

        $categories = BundleCategory::whereIn('slug', [
            'gift-packages',
            'welcome-packages',
            'custom-packages',
        ])->get()->keyBy('slug');

        $tags = BundleTag::orderBy('id')->pluck('id');
        $badges = BundleBadge::orderBy('id')->pluck('id');

        $sampleFile = database_path('seeders/samples/sample.svg');

        foreach ($this->bundles() as $index => $definition) {
            $category = $categories->get($definition['category']);

            if (! $category) {
                continue;
            }

            $bom = $this->resolveBom($definition['bom'], $variations);
            $brandings = $this->resolveBrandings($definition['brandings'], $variations);

            if ($bom === null || $brandings === null) {
                continue;
            }

            $bundle = (new CreateBundleAction)->execute([
                'name' => $definition['name'],
                'slug' => $definition['slug'],
                'bundle_sepidar_code' => 'BND-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                'bundle_type' => $definition['bundle_type'],
                'short_description' => $definition['short_description'],
                'long_description' => $definition['long_description'],
                'site_description' => $definition['site_description'],
                'sale_description' => $definition['sale_description'],
                'brief_description' => $definition['brief_description'],
                'moq' => $definition['moq'],
                'is_archived' => false,
                'minimum_order_quantity' => $definition['minimum_order_quantity'],
                'unit_packing_time_min' => 30,
                'bundle_category_id' => $category->getKey(),
                'bundle_tag_ids' => $tags->slice($index % max(1, $tags->count()), 2)->values()->all(),
                'bundle_badge_ids' => $badges->slice($index % max(1, $badges->count()), 1)->values()->all(),
                'bom' => $bom,
                'brandings' => $brandings,
            ]);

            if (file_exists($sampleFile)) {
                $bundle->addMedia($sampleFile)->preservingOriginal()->toMediaCollection('featured_image');
                $bundle->addMedia($sampleFile)->preservingOriginal()->toMediaCollection('brief_gallery');
            }

            $bundle->update([
                'assemble_time' => 8 + ($index * 2),
                'extra_fees' => 8 + $index,
            ]);

            (new RecalculateBundlePriceAction)->execute($bundle);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function bundles(): array
    {
        return [
            [
                'name' => 'مهنا',
                'slug' => 'mohana',
                'bundle_type' => 'odm',
                'category' => 'gift-packages',
                'short_description' => 'پکیج هدیه مهنا با جعبه مقوایی، فلوک و لیوان کاغذی',
                'long_description' => 'پکیج هدیه مهنا شامل جعبه مقوایی، فلوک و لیوان کاغذی است که با پلاک و باندرول برندسازی می‌شود.',
                'site_description' => 'پکیج هدیه مهنا؛ ترکیبی از اقلام کاربردی با بسته‌بندی شیک برای هدیه دادن.',
                'sale_description' => 'پکیج هدیه مهنا با امکان سفارش از ۱۰۰ عدد و برندسازی اختصاصی.',
                'brief_description' => 'پکیج هدیه مهنا',
                'moq' => ['level_one' => 100, 'level_two' => 200, 'level_three' => 300],
                'minimum_order_quantity' => 100,
                'bom' => [
                    ['product' => 'cardboard-box-khakestari', 'quantity' => 1, 'check_mode' => 'mandatory', 'is_changeable' => false, 'change_type' => null],
                    ['product' => 'fluke-narenji', 'quantity' => 1, 'check_mode' => 'normal', 'is_changeable' => true, 'change_type' => null],
                    ['product' => 'paper-cup-sefid', 'quantity' => 1, 'check_mode' => 'normal', 'is_changeable' => true, 'change_type' => null],
                ],
                'brandings' => ['plaque-zard', 'banderole-ghermez'],
            ],
            [
                'name' => 'چله نشین',
                'slug' => 'chele-neshin',
                'bundle_type' => 'odm',
                'category' => 'welcome-packages',
                'short_description' => 'پکیج خوش‌آمدگویی چله نشین با قاب عکس، گلدان سرامیکی و مجسمه تزئینی',
                'long_description' => 'پکیج چله نشین شامل قاب عکس، گلدان سرامیکی و مجسمه تزئینی است و با جاسوییچی و برچسب برندسازی می‌شود.',
                'site_description' => 'پکیج چله نشین؛ انتخابی گرم برای خوش‌آمدگویی و قدردانی از مهمانان.',
                'sale_description' => 'پکیج چله نشین با حداقل سفارش ۲۰۰ عدد و امکان برندسازی.',
                'brief_description' => 'پکیج خوش‌آمدگویی چله نشین',
                'moq' => ['level_one' => 200, 'level_two' => 400, 'level_three' => 600],
                'minimum_order_quantity' => 200,
                'bom' => [
                    ['product' => 'photo-frame-sefid', 'quantity' => 1, 'check_mode' => 'mandatory', 'is_changeable' => false, 'change_type' => null],
                    ['product' => 'ceramic-pot-sefid', 'quantity' => 1, 'check_mode' => 'normal', 'is_changeable' => true, 'change_type' => null],
                    ['product' => 'decorative-statue-khakestari', 'quantity' => 1, 'check_mode' => 'normal', 'is_changeable' => true, 'change_type' => null],
                ],
                'brandings' => ['keychain-khakestari', 'label-abi'],
            ],
            [
                'name' => 'آراما',
                'slug' => 'arama',
                'bundle_type' => 'oem',
                'category' => 'custom-packages',
                'short_description' => 'پکیج هدیه سازمانی آراما با هاردباکس، بشقاب کاغذی و پاکت نامه',
                'long_description' => 'پکیج آراما شامل هاردباکس، بشقاب کاغذی (با جایگزین دستمال کاغذی) و پاکت نامه است و با مدال و کارت ویزیت برندسازی می‌شود.',
                'site_description' => 'پکیج هدیه سازمانی آراما؛ مناسب برای قدردانی از مشتریان و همکاران.',
                'sale_description' => 'پکیج آراما با حداقل سفارش ۵۰ عدد و امکان انتخاب اقلام جایگزین.',
                'brief_description' => 'پکیج هدیه سازمانی آراما',
                'moq' => ['level_one' => 50, 'level_two' => 100, 'level_three' => 150],
                'minimum_order_quantity' => 50,
                'bom' => [
                    ['product' => 'hardbox-meshki', 'quantity' => 1, 'check_mode' => 'mandatory', 'is_changeable' => false, 'change_type' => null],
                    ['product' => 'paper-plate-sefid', 'quantity' => 1, 'check_mode' => 'normal', 'is_changeable' => true, 'change_type' => 'alternative', 'alternatives' => [['product' => 'paper-napkin-sefid', 'quantity' => 1]]],
                    ['product' => 'envelope-sefid', 'quantity' => 1, 'check_mode' => 'normal', 'is_changeable' => true, 'change_type' => null],
                ],
                'brandings' => ['medal-zard', 'business-card-sefid'],
            ],
            [
                'name' => 'شب آواز',
                'slug' => 'shab-avaz',
                'bundle_type' => 'oem',
                'category' => 'gift-packages',
                'short_description' => 'پکیج هدیه شب آواز با فلوک، جعبه مقوایی و لیوان کاغذی',
                'long_description' => 'پکیج شب آواز شامل فلوک، جعبه مقوایی با طراحی اختصاصی و لیوان کاغذی (با جایگزین بشقاب کاغذی) است و با پلاک و کارت پستال برندسازی می‌شود.',
                'site_description' => 'پکیج شب آواز؛ ترکیبی از هدایای مناسبتی با طراحی اختصاصی.',
                'sale_description' => 'پکیج شب آواز با حداقل سفارش ۱۵۰ عدد و امکان طراحی اختصاصی جعبه.',
                'brief_description' => 'پکیج هدیه شب آواز',
                'moq' => ['level_one' => 150, 'level_two' => 300, 'level_three' => 450],
                'minimum_order_quantity' => 150,
                'bom' => [
                    ['product' => 'fluke-narenji', 'quantity' => 1, 'check_mode' => 'mandatory', 'is_changeable' => false, 'change_type' => null],
                    ['product' => 'cardboard-box-khakestari', 'quantity' => 1, 'check_mode' => 'normal', 'is_changeable' => true, 'change_type' => 'custom_design'],
                    ['product' => 'paper-cup-sefid', 'quantity' => 1, 'check_mode' => 'normal', 'is_changeable' => true, 'change_type' => 'alternative', 'alternatives' => [['product' => 'paper-plate-sefid', 'quantity' => 1]]],
                ],
                'brandings' => ['plaque-zard', 'postcard-zard'],
            ],
            [
                'name' => 'پکیج ساده',
                'slug' => 'simple-package',
                'bundle_type' => 'odm',
                'category' => 'custom-packages',
                'short_description' => 'پکیج ساده با جعبه مقوایی و فلوک',
                'long_description' => 'پکیج ساده شامل جعبه مقوایی و فلوک است و بدون برندسازی ارائه می‌شود.',
                'site_description' => 'پکیج ساده؛ گزینه‌ای اقتصادی برای بسته‌بندی و هدیه.',
                'sale_description' => 'پکیج ساده با حداقل سفارش ۲۵ عدد و بدون برندسازی.',
                'brief_description' => 'پکیج ساده',
                'moq' => ['level_one' => 25, 'level_two' => 50, 'level_three' => 75],
                'minimum_order_quantity' => 25,
                'bom' => [
                    ['product' => 'cardboard-box-khakestari', 'quantity' => 1, 'check_mode' => 'mandatory', 'is_changeable' => false, 'change_type' => null],
                    ['product' => 'fluke-narenji', 'quantity' => 1, 'check_mode' => 'normal', 'is_changeable' => true, 'change_type' => null],
                ],
                'brandings' => [],
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  Collection<string, Product>  $variations
     * @return array<int, array<string, mixed>>|null
     */
    protected function resolveBom(array $items, $variations): ?array
    {
        $resolved = [];

        foreach ($items as $item) {
            $product = $variations->get($item['product']);

            if (! $product) {
                return null;
            }

            $alternatives = null;

            if (! empty($item['alternatives'])) {
                $alternatives = [];

                foreach ($item['alternatives'] as $alternative) {
                    $alternativeProduct = $variations->get($alternative['product']);

                    if (! $alternativeProduct) {
                        return null;
                    }

                    $alternatives[] = [
                        'product_id' => $alternativeProduct->getKey(),
                        'quantity' => $alternative['quantity'] ?? 1,
                    ];
                }
            }

            $resolved[] = [
                'product_id' => $product->getKey(),
                'quantity' => $item['quantity'] ?? 1,
                'check_mode' => $item['check_mode'] ?? 'normal',
                'is_changeable' => $item['is_changeable'] ?? true,
                'change_type' => $item['change_type'] ?? null,
                'alternatives' => $alternatives,
                'children' => [],
            ];
        }

        return $resolved;
    }

    /**
     * @param  array<int, string>  $items
     * @param  Collection<string, Product>  $variations
     * @return array<int, array<string, mixed>>|null
     */
    protected function resolveBrandings(array $items, $variations): ?array
    {
        $resolved = [];

        foreach ($items as $slug) {
            $product = $variations->get($slug);

            if (! $product) {
                return null;
            }

            $resolved[] = [
                'product_id' => $product->getKey(),
                'width' => 10,
                'height' => 5,
                'mockup_media_id' => null,
                'description' => 'چاپ لوگو',
            ];
        }

        return $resolved;
    }
}
