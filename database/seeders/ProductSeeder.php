<?php

namespace Database\Seeders;

use App\Actions\Product\CreateProductAction;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Color;
use App\Models\Product;
use App\Models\UnitOfMeasure;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $brand = Brand::first();
        $countUom = UnitOfMeasure::whereKey(UnitOfMeasure::COUNT_ID)->first();

        if (! $brand || ! $countUom) {
            return;
        }

        $sampleFile = database_path('seeders/samples/sample.svg');

        foreach ($this->products() as $index => $definition) {
            $category = Category::where('slug', $definition['category'])->first();
            $color = Color::where('name', $definition['color'])->first();

            if (! $category || ! $color) {
                continue;
            }

            $product = Product::where('slug', $definition['slug'])->first();

            if (! $product) {
                $product = (new CreateProductAction)->execute([
                    'product_type' => $definition['product_type'],
                    'name' => $definition['name'],
                    'slug' => $definition['slug'],
                    'product_sepidar_code' => 'PRD-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                    'is_brandable' => $definition['is_brandable'],
                    'category_id' => $category->getKey(),
                    'brand_id' => $brand->getKey(),
                    'unit_of_measure_id' => $countUom->getKey(),
                    'short_description' => $definition['short_description'],
                    'long_description' => $definition['long_description'],
                    'weight' => $definition['weight'],
                    'length' => $definition['length'],
                    'width' => $definition['width'],
                    'height' => $definition['height'],
                    'has_fixed_size' => $definition['has_fixed_size'],
                    'size_type' => $definition['size_type'],
                    'box_length' => $definition['box_length'],
                    'box_width' => $definition['box_width'],
                    'box_height' => $definition['box_height'],
                    'material' => $definition['material'],
                    'storage_info' => $definition['storage_info'],
                    'has_expiration' => $definition['has_expiration'],
                    'expiration_date' => $definition['expiration_date'],
                    'needs_serial' => $definition['needs_serial'],
                    'variations' => [[
                        'name' => $definition['variation_name'],
                        'slug' => $definition['variation_slug'],
                        'color_id' => $color->getKey(),
                    ]],
                ]);
            }

            if ($product->getMedia('featured_image')->isEmpty() && file_exists($sampleFile)) {
                $product->addMedia($sampleFile)
                    ->preservingOriginal()
                    ->toMediaCollection('featured_image');
            }

            if ($definition['has_files'] && $product->getMedia('product-files')->isEmpty() && file_exists($sampleFile)) {
                $product->addMedia($sampleFile)
                    ->preservingOriginal()
                    ->withCustomProperties([
                        'title' => 'فایل نمونه',
                        'reupload_on_replacement' => false,
                    ])
                    ->toMediaCollection('product-files');
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function products(): array
    {
        return [
            $this->product('پلاک', 'plaque', 'plaque-zard', 'general', true, true, 'accessories', 'زرد', 'پلاک فلزی تبلیغاتی', 'فلز', 0.05, 5, 3, 0.2, 'unboxed'),
            $this->product('جاسوییچی', 'keychain', 'keychain-khakestari', 'general', true, true, 'accessories', 'خاکستری', 'جاسوییچی فلزی تبلیغاتی', 'فلز', 0.03, 4, 2, 0.2, 'unboxed'),
            $this->product('مدال یادبود', 'medal', 'medal-zard', 'general', true, true, 'accessories', 'زرد', 'مدال یادبود تبلیغاتی', 'فلز', 0.04, 6, 6, 0.3, 'unboxed'),
            $this->product('آویز خودرو', 'car-hanger', 'car-hanger-meshki', 'general', true, false, 'accessories', 'مشکی', 'آویز خودرو تبلیغاتی', 'پارچه', 0.02, 8, 4, 0.2, 'unboxed'),
            $this->product('دستبند پارچه‌ای', 'fabric-bracelet', 'fabric-bracelet-abi', 'general', true, false, 'handwoven-textiles', 'آبی', 'دستبند پارچه‌ای تبلیغاتی', 'پارچه', 0.02, 20, 2, 0.2, 'unboxed'),
            $this->product('آویز کیف', 'bag-hanger', 'bag-hanger-ghermez', 'general', true, false, 'accessories', 'قرمز', 'آویز کیف تبلیغاتی', 'فلز', 0.02, 5, 3, 0.2, 'unboxed'),
            $this->product('قاب عکس', 'photo-frame', 'photo-frame-sefid', 'general', false, true, 'pottery-and-ceramics', 'سفید', 'قاب عکس سرامیکی', 'سرامیک', 0.3, 15, 20, 2, 'boxed', 16, 21, 3),
            $this->product('گلدان سرامیکی', 'ceramic-pot', 'ceramic-pot-sefid', 'general', false, true, 'pottery-and-ceramics', 'سفید', 'گلدان سرامیکی تزئینی', 'سرامیک', 0.5, 12, 12, 20, 'boxed', 13, 13, 21),
            $this->product('مجسمه تزئینی', 'decorative-statue', 'decorative-statue-khakestari', 'general', false, true, 'pottery-and-ceramics', 'خاکستری', 'مجسمه تزئینی سرامیکی', 'سرامیک', 0.4, 10, 8, 18, 'boxed', 11, 9, 19),
            $this->product('لیوان کاغذی', 'paper-cup', 'paper-cup-sefid', 'general', false, false, 'boxes-and-cartons', 'سفید', 'لیوان کاغذی تبلیغاتی', 'کاغذ', 0.01, 8, 8, 10, 'unboxed', null, null, null, true),
            $this->product('بشقاب کاغذی', 'paper-plate', 'paper-plate-sefid', 'general', false, false, 'boxes-and-cartons', 'سفید', 'بشقاب کاغذی تبلیغاتی', 'کاغذ', 0.01, 20, 20, 1, 'unboxed', null, null, null, true),
            $this->product('دستمال کاغذی', 'paper-napkin', 'paper-napkin-sefid', 'general', false, false, 'boxes-and-cartons', 'سفید', 'دستمال کاغذی تبلیغاتی', 'کاغذ', 0.005, 15, 15, 0.5, 'unboxed', null, null, null, true),
            $this->product('باندرول', 'banderole', 'banderole-ghermez', 'printed', true, true, 'bags-and-sacks', 'قرمز', 'باندرول چاپی', 'کاغذ', 0.01, 20, 5, 0.1, 'unboxed'),
            $this->product('برچسب', 'label', 'label-abi', 'printed', true, true, 'bags-and-sacks', 'آبی', 'برچسب چاپی', 'کاغذ', 0.005, 10, 10, 0.1, 'unboxed'),
            $this->product('کارت ویزیت', 'business-card', 'business-card-sefid', 'printed', true, false, 'stationery', 'سفید', 'کارت ویزیت چاپی', 'کاغذ', 0.005, 9, 5, 0.1, 'unboxed'),
            $this->product('کارت پستال', 'postcard', 'postcard-zard', 'printed', true, false, 'stationery', 'زرد', 'کارت پستال چاپی', 'کاغذ', 0.01, 15, 10, 0.1, 'unboxed'),
            $this->product('جعبه مقوایی', 'cardboard-box', 'cardboard-box-khakestari', 'printed', false, true, 'boxes-and-cartons', 'خاکستری', 'جعبه مقوایی چاپی', 'مقوا', 0.2, 20, 15, 10, 'boxed', 21, 16, 11, true),
            $this->product('فلوک', 'fluke', 'fluke-narenji', 'printed', false, true, 'boxes-and-cartons', 'نارنجی', 'فلوک چاپی', 'مقوا', 0.15, 18, 12, 8, 'boxed', 19, 13, 9, true),
            $this->product('هاردباکس', 'hardbox', 'hardbox-meshki', 'printed', false, false, 'boxes-and-cartons', 'مشکی', 'هاردباکس چاپی', 'مقوا', 0.25, 25, 20, 12, 'boxed', 26, 21, 13, true),
            $this->product('پاکت نامه', 'envelope', 'envelope-sefid', 'printed', false, false, 'boxes-and-cartons', 'سفید', 'پاکت نامه چاپی', 'کاغذ', 0.01, 22, 11, 0.2, 'unboxed', null, null, null, true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function product(
        string $name,
        string $slug,
        string $variationSlug,
        string $productType,
        bool $isBrandable,
        bool $hasFiles,
        string $category,
        string $color,
        string $shortDescription,
        string $material,
        float $weight,
        float $length,
        float $width,
        float $height,
        string $sizeType,
        ?float $boxLength = null,
        ?float $boxWidth = null,
        ?float $boxHeight = null,
        bool $hasExpiration = false,
        ?string $expirationDate = null,
    ): array {
        return [
            'name' => $name,
            'slug' => $slug,
            'variation_slug' => $variationSlug,
            'product_type' => $productType,
            'is_brandable' => $isBrandable,
            'has_files' => $hasFiles,
            'category' => $category,
            'variation_name' => $color,
            'color' => $color,
            'short_description' => $shortDescription,
            'long_description' => $shortDescription,
            'weight' => $weight,
            'length' => $length,
            'width' => $width,
            'height' => $height,
            'has_fixed_size' => true,
            'size_type' => $sizeType,
            'box_length' => $boxLength,
            'box_width' => $boxWidth,
            'box_height' => $boxHeight,
            'material' => $material,
            'storage_info' => 'دور از رطوبت و نور مستقیم نگهداری شود',
            'has_expiration' => $hasExpiration,
            'expiration_date' => $hasExpiration ? ($expirationDate ?? now()->addYear()->toDateString()) : null,
            'needs_serial' => false,
        ];
    }
}
