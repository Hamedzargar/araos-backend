<?php

namespace Database\Seeders;

use App\Actions\Product\CreateProductAction;
use App\Enums\InquiryStatus;
use App\Enums\InquirySupplierStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Inquiry;
use App\Models\InquirySupplier;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\UnitOfMeasure;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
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

        foreach ($products as $productData) {
            $quotedPrice = $productData['quoted_price'] ?? null;
            unset($productData['quoted_price']);

            $product = (new CreateProductAction)->execute($productData);
            $created[$product->slug] = $product;

            if ($quotedPrice !== null) {
                $product->suppliers()->updateExistingPivot($supplier->getKey(), [
                    'last_quoted_price' => $quotedPrice,
                    'last_quoted_at' => now(),
                ]);

                $inquiry = Inquiry::create([
                    'product_id' => $product->getKey(),
                    'bundle_id' => null,
                    'is_manual' => false,
                    'status' => InquiryStatus::Submitted->value,
                    'expires_at' => now()->addDays(45),
                    'currency' => 'IRT',
                    'submitted_at' => now(),
                ]);

                InquirySupplier::create([
                    'inquiry_id' => $inquiry->getKey(),
                    'supplier_id' => $supplier->getKey(),
                    'status' => InquirySupplierStatus::Submitted->value,
                    'price' => $quotedPrice,
                    'currency' => 'IRT',
                    'lead_time_days' => 5,
                    'submitted_at' => now(),
                ]);
            }
        }

        // Ensure each product has at least one variation
        $variationData = [
            'sample-product' => [
                'name' => 'نمونه محصول چاپ - قرمز',
                'slug' => 'sample-product-red',
                'metadata' => ['color' => 'قرمز'],
            ],
            'sample-branding-product' => [
                'name' => 'نمونه محصول برندینگ - آبی',
                'slug' => 'sample-branding-product-blue',
                'metadata' => ['color' => 'آبی'],
            ],
            'sample-general-product' => [
                'name' => 'نمونه محصول عمومی - سبز',
                'slug' => 'sample-general-product-green',
                'metadata' => ['color' => 'سبز'],
            ],
            'sample-printed-mug' => [
                'name' => 'ماگ چاپی - مشکی',
                'slug' => 'sample-printed-mug-black',
                'metadata' => ['color' => 'مشکی'],
            ],
            'sample-archived-product' => [
                'name' => 'محصول بایگانی‌شده - خاکستری',
                'slug' => 'sample-archived-product-gray',
                'metadata' => ['color' => 'خاکستری'],
            ],
        ];

        foreach ($variationData as $parentSlug => $variation) {
            if (isset($created[$parentSlug])) {
                $parent = $created[$parentSlug];
                (new CreateProductAction)->execute([
                    'name' => $variation['name'],
                    'slug' => $variation['slug'],
                    'product_type' => $parent->product_type,
                    'is_active' => $parent->is_active,
                    'parent_id' => $parent->getKey(),
                    'metadata' => $variation['metadata'],
                    'category_id' => $parent->category_id,
                    'brand_id' => $parent->brand_id,
                    'unit_of_measure_id' => $parent->unit_of_measure_id,
                ]);
            }
        }
    }
}