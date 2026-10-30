<?php

namespace Database\Seeders;

use App\Actions\Product\AssignProductSuppliersAction;
use App\Actions\Product\CreateProductAction;
use App\Enums\InquiryStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Color;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Models\UnitOfMeasure;
use App\Support\ExchangeRate;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Sale = supply × this markup, which keeps the bundle margin above the
     * 30% sellability threshold (1.6 → ~37%).
     */
    protected const SALE_MARKUP = 1.6;

    public function run(): void
    {
        // Idempotent: skip when products already exist.

        if (Product::where('slug', 'sample-product')->exists()) {
            return;
        }

        $supplier = Supplier::first();
        $printing = Category::where('slug', 'printing')->first();
        $branding = Category::where('slug', 'branding')->first();
        $brand = Brand::first();
        $countUom = UnitOfMeasure::whereKey(UnitOfMeasure::COUNT_ID)->first();
        $kgUom = UnitOfMeasure::where('name', 'Kilogram')->first();

        if (! $supplier || ! $printing || ! $brand || ! $countUom) {
            return;
        }

        $products = [
            [
                'name' => 'نمونه محصول چاپ',
                'slug' => 'sample-product',
                'product_type' => 'printed',
                'short_description' => 'محصول نمونه چاپی با قابلیت شخصی‌سازی',
                'long_description' => 'توضیحات کامل محصول نمونه چاپی برای تست سناریوهای مختلف',
                'is_customizable' => true,
                'is_active' => true,
                'weight' => 0.5,
                'length' => 30,
                'width' => 20,
                'height' => 5,
                'has_fixed_size' => false,
                'size_type' => 'boxed',
                'box_length' => 35,
                'box_width' => 25,
                'box_height' => 10,
                'material' => 'کاغذ گلاسه',
                'material_uom_id' => $kgUom?->getKey(),
                'storage_info' => 'در دمای اتاق و دور از رطوبت نگهداری شود',
                'has_expiration' => false,
                'needs_serial' => false,
                'category_id' => $printing->getKey(),
                'brand_id' => $brand->getKey(),
                'unit_of_measure_id' => $countUom->getKey(),
                'suppliers' => [[
                    'id' => $supplier->getKey(),
                    'is_primary' => true,
                    'inquiries_enabled' => true,
                    'supplier_sku' => 'SP-001',
                ]],
                'quoted_price' => 120000,
            ],
            [
                'name' => 'نمونه محصول برندینگ',
                'slug' => 'sample-branding-product',
                'product_type' => 'branding',
                'short_description' => 'محصول نمونه برندینگ با ابعاد ثابت',
                'is_customizable' => true,
                'is_active' => true,
                'weight' => 0.25,
                'length' => 15,
                'width' => 10,
                'height' => 2,
                'has_fixed_size' => true,
                'size_type' => 'unboxed',
                'material' => 'پلاستیک',
                'material_uom_id' => $kgUom?->getKey(),
                'storage_info' => 'دور از نور مستقیم آفتاب',
                'has_expiration' => false,
                'needs_serial' => true,
                'category_id' => $branding->getKey(),
                'brand_id' => $brand->getKey(),
                'unit_of_measure_id' => $countUom->getKey(),
                'suppliers' => [[
                    'id' => $supplier->getKey(),
                    'is_primary' => true,
                    'inquiries_enabled' => true,
                    'supplier_sku' => 'SP-002',
                ]],
                'quoted_price' => 85000,
            ],
            [
                'name' => 'نمونه محصول عمومی',
                'slug' => 'sample-general-product',
                'product_type' => 'general',
                'short_description' => 'محصول عمومی با تاریخ انقضا',
                'is_active' => true,
                'weight' => 1.2,
                'length' => 40,
                'width' => 30,
                'height' => 15,
                'has_fixed_size' => true,
                'size_type' => 'boxed',
                'box_length' => 45,
                'box_width' => 35,
                'box_height' => 20,
                'storage_info' => 'نگهداری در جای خشک و خنک',
                'has_expiration' => true,
                'expiration_date' => now()->addMonths(6),
                'needs_serial' => false,
                'category_id' => $printing->getKey(),
                'brand_id' => $brand->getKey(),
                'unit_of_measure_id' => $countUom->getKey(),
                'suppliers' => [[
                    'id' => $supplier->getKey(),
                    'is_primary' => true,
                    'inquiries_enabled' => true,
                    'supplier_sku' => 'SP-003',
                ]],
                'quoted_price' => 45000,
            ],
            [
                'name' => 'ماگ چاپی',
                'slug' => 'sample-printed-mug',
                'product_type' => 'printed',
                'short_description' => 'ماگ سرامیکی با ابعاد ثابت',
                'is_customizable' => true,
                'is_active' => true,
                'weight' => 0.4,
                'has_fixed_size' => true,
                'size_type' => 'boxed',
                'box_length' => 10,
                'box_width' => 10,
                'box_height' => 12,
                'material' => 'سرامیک',
                'material_uom_id' => $kgUom?->getKey(),
                'storage_info' => 'شکننده - با دقت حمل شود',
                'has_expiration' => false,
                'needs_serial' => false,
                'category_id' => $printing->getKey(),
                'brand_id' => $brand->getKey(),
                'unit_of_measure_id' => $countUom->getKey(),
                'suppliers' => [[
                    'id' => $supplier->getKey(),
                    'is_primary' => true,
                    'inquiries_enabled' => true,
                    'supplier_sku' => 'SP-004',
                ]],
                'quoted_price' => 65000,
            ],
            [
                'name' => 'ساک دستی تبلیغاتی',
                'slug' => 'sample-tote-bag',
                'product_type' => 'printed',
                'short_description' => 'ساک دستی پارچه‌ای با قابلیت چاپ',
                'is_customizable' => true,
                'is_active' => true,
                'weight' => 0.3,
                'has_fixed_size' => true,
                'size_type' => 'unboxed',
                'material' => 'پارچه',
                'material_uom_id' => $kgUom?->getKey(),
                'storage_info' => 'دور از رطوبت نگهداری شود',
                'has_expiration' => false,
                'needs_serial' => false,
                'category_id' => $printing->getKey(),
                'brand_id' => $brand->getKey(),
                'unit_of_measure_id' => $countUom->getKey(),
                'suppliers' => [[
                    'id' => $supplier->getKey(),
                    'is_primary' => true,
                    'inquiries_enabled' => true,
                    'supplier_sku' => 'SP-005',
                ]],
                'quoted_price' => 95000,
            ],
            [
                'name' => 'دفتر یادداشت',
                'slug' => 'sample-notebook',
                'product_type' => 'general',
                'short_description' => 'دفتر یادداشت جلددار',
                'is_active' => true,
                'has_fixed_size' => true,
                'size_type' => 'boxed',
                'box_length' => 15,
                'box_width' => 21,
                'box_height' => 2,
                'storage_info' => 'در جای خشک نگهداری شود',
                'has_expiration' => false,
                'needs_serial' => false,
                'category_id' => $printing->getKey(),
                'brand_id' => $brand->getKey(),
                'unit_of_measure_id' => $countUom->getKey(),
                'suppliers' => [[
                    'id' => $supplier->getKey(),
                    'is_primary' => true,
                    'inquiries_enabled' => true,
                    'supplier_sku' => 'SP-006',
                ]],
                'quoted_price' => 35000,
            ],
            [
                'name' => 'محصول بایگانی‌شده',
                'slug' => 'sample-archived-product',
                'product_type' => 'general',
                'short_description' => 'محصول نمونه بایگانی‌شده برای تست فیلتر آرشیو',
                'is_active' => false,
                'is_archived' => true,
                'category_id' => $printing->getKey(),
                'brand_id' => $brand->getKey(),
                'unit_of_measure_id' => $countUom->getKey(),
            ],
        ];

        $created = [];
        $catalog = [];

        foreach ($products as $productData) {
            $quotedPrice = $productData['quoted_price'] ?? null;
            $suppliers = $productData['suppliers'] ?? [];
            unset($productData['quoted_price'], $productData['suppliers']);

            $product = (new CreateProductAction)->execute($productData);
            $created[$product->slug] = $product;
            $catalog[$product->slug] = ['suppliers' => $suppliers, 'quoted_price' => $quotedPrice];

            if (! empty($suppliers)) {
                (new AssignProductSuppliersAction)->execute($product, $suppliers);
            }
        }

        // Ensure each product has at least one variation
        $variationData = [
            'sample-product' => [
                'name' => 'قرمز',
                'slug' => 'sample-product-red',
                'color' => 'قرمز',
            ],
            'sample-branding-product' => [
                'name' => 'آبی',
                'slug' => 'sample-branding-product-blue',
                'color' => 'آبی',
            ],
            'sample-general-product' => [
                'name' => 'سبز',
                'slug' => 'sample-general-product-green',
                'color' => 'سبز',
            ],
            'sample-printed-mug' => [
                'name' => 'مشکی',
                'slug' => 'sample-printed-mug-black',
                'color' => 'مشکی',
            ],
            'sample-tote-bag' => [
                'name' => 'زرد',
                'slug' => 'sample-tote-bag-yellow',
                'color' => 'زرد',
            ],
            'sample-notebook' => [
                'name' => 'بنفش',
                'slug' => 'sample-notebook-purple',
                'color' => 'بنفش',
            ],
            'sample-archived-product' => [
                'name' => 'خاکستری',
                'slug' => 'sample-archived-product-gray',
                'color' => 'خاکستری',
            ],
        ];

        foreach ($variationData as $parentSlug => $variation) {
            if (! isset($created[$parentSlug])) {
                continue;
            }

            $parent = $created[$parentSlug];

            $variationProduct = (new CreateProductAction)->execute([
                'name' => $variation['name'],
                'slug' => $variation['slug'],
                'product_type' => $parent->product_type,
                'is_active' => $parent->is_active,
                'parent_id' => $parent->getKey(),
                'color_id' => Color::where('name', $variation['color'])->value('id'),
                'brand_id' => $parent->brand_id,
                'unit_of_measure_id' => $parent->unit_of_measure_id,
            ]);

            $info = $catalog[$parentSlug] ?? null;

            if (! $info) {
                continue;
            }

            // Sourcing happens per variation: connect the suppliers and open the
            // product-scoped inquiry on the variation (never the root product).
            if (! empty($info['suppliers'])) {
                (new AssignProductSuppliersAction)->execute($variationProduct, $info['suppliers']);
            }

            if ($info['quoted_price'] !== null) {
                $variationProduct->suppliers()->updateExistingPivot($supplier->getKey(), [
                    'last_quoted_price' => $info['quoted_price'],
                    'last_quoted_price_dollar' => ExchangeRate::tomanToDollar($info['quoted_price']),
                    'last_quoted_at' => now(),
                ]);

                $quote = SupplierQuote::create([
                    'product_id' => $variationProduct->getKey(),
                    'supplier_id' => $supplier->getKey(),
                    'can_supply' => true,
                    'offered_price' => $info['quoted_price'],
                    'offered_price_dollar' => ExchangeRate::tomanToDollar($info['quoted_price']),
                    'price_ttl' => now()->addDays(30),
                    'submitted_at' => now(),
                ]);

                $quote->leadTimes()->create([
                    'max_quantity' => 100,
                    'normal_days' => 7,
                    'vip_days' => 3,
                ]);

                $saleToman = (int) round($info['quoted_price'] * self::SALE_MARKUP);

                Inquiry::create([
                    'product_id' => $variationProduct->getKey(),
                    'is_manual' => false,
                    'request_code' => Inquiry::generateRequestCode(),
                    'status' => InquiryStatus::Approved->value,
                    'currency' => 'IRT',
                    // Supply + sale both priced so every bundle using this
                    // variation can become sellable.
                    'sale_price_toman' => $saleToman,
                    'sale_price_dollar' => ExchangeRate::tomanToDollar($saleToman),
                    'sale_price_set_at' => now(),
                    'need_sale_review' => false,
                ]);
            }
        }
    }
}
