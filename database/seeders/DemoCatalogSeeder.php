<?php

namespace Database\Seeders;

use App\Actions\Bundle\CreateBundleAction;
use App\Actions\Inquiry\SubmitInquiryAction;
use App\Actions\Product\CreateProductAction;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\UnitOfMeasure;
use Illuminate\Database\Seeder;

class DemoCatalogSeeder extends Seeder
{
    public function run(): void
    {
        // Idempotent: skip when demo products already exist.
        if (Product::where('slug', 't-shirt')->exists()) {
            return;
        }

        $suppliers = Supplier::orderBy('id')->get();
        $printing = Category::where('slug', 'printing')->first();
        $branding = Category::where('slug', 'branding')->first();
        $brand = Brand::first();
        $uom = UnitOfMeasure::whereKey(UnitOfMeasure::COUNT_ID)->first();

        $primarySupplier = $suppliers[0] ?? null;

        if (! $primarySupplier) {
            return;
        }

        $products = [
            [
                'name' => 'تی‌شرت تبلیغاتی',
                'slug' => 't-shirt',
                'product_type' => 'printed',
                'short_description' => 'تی‌شرت تبلیغاتی با قابلیت چاپ',
                'is_customizable' => true,
                'category_id' => $printing?->getKey(),
                'brand_id' => $brand?->getKey(),
                'unit_of_measure_id' => $uom?->getKey(),
                'suppliers' => [[
                    'id' => $primarySupplier->getKey(),
                    'is_primary' => true,
                    'inquiries_enabled' => true,
                    'supplier_sku' => 'TS-100',
                ]],
            ],
            [
                'name' => 'ماگ سرامیکی',
                'slug' => 'ceramic-mug',
                'product_type' => 'printed',
                'short_description' => 'ماگ سرامیکی برای چاپ لوگو',
                'is_customizable' => true,
                'category_id' => $printing?->getKey(),
                'unit_of_measure_id' => $uom?->getKey(),
                'suppliers' => [[
                    'id' => $primarySupplier->getKey(),
                    'is_primary' => true,
                    'inquiries_enabled' => true,
                    'supplier_sku' => 'MG-200',
                ]],
            ],
            [
                'name' => 'کارت ویزیت',
                'slug' => 'business-card',
                'product_type' => 'printed',
                'short_description' => 'کارت ویزیت لمینت‌شده',
                'category_id' => $printing?->getKey(),
                'unit_of_measure_id' => $uom?->getKey(),
                'suppliers' => [[
                    'id' => $primarySupplier->getKey(),
                    'is_primary' => true,
                    'inquiries_enabled' => true,
                    'supplier_sku' => 'BC-300',
                ]],
            ],
            [
                'name' => 'استیکر برند',
                'slug' => 'brand-sticker',
                'product_type' => 'branding',
                'short_description' => 'استیکر برندینگ ضدآب',
                'is_customizable' => true,
                'category_id' => $branding?->getKey(),
                'unit_of_measure_id' => $uom?->getKey(),
                'suppliers' => [[
                    'id' => $primarySupplier->getKey(),
                    'is_primary' => true,
                    'inquiries_enabled' => true,
                    'supplier_sku' => 'ST-400',
                ]],
            ],
        ];

        $createdProducts = [];

        foreach ($products as $productData) {
            $createdProducts[] = (new CreateProductAction)->execute($productData);
        }

        // Build a demo bundle containing the first two products.
        $bundle = (new CreateBundleAction)->execute([
            'name' => 'پکیج شروع تبلیغات',
            'slug' => 'starter-promo-pack',
            'bundle_type' => 'odm',
            'site_description' => 'پکیج کامل برای شروع تبلیغات برند',
            'sale_description' => 'پکیج کامل برای شروع تبلیغات برند',
            'brief_description' => 'پکیج شروع تبلیغات',
            'moq' => ['level_one' => 10, 'level_two' => 50, 'level_three' => 100],
            'is_active' => true,
            'is_archived' => false,
            'minimum_order_quantity' => 1,
            'unit_packing_time_min' => 30,
            'category_id' => $printing?->getKey(),
            'bom' => collect($createdProducts)->take(2)->map(fn (Product $product) => [
                'product_id' => $product->getKey(),
                'quantity' => 1,
                'check_mode' => 'normal',
                'is_changeable' => true,
                'change_type' => null,
                'alternatives' => null,
                'children' => [],
            ])->values()->all(),
            'brandings' => collect($createdProducts)->take(2)->map(fn (Product $product) => [
                'product_id' => $product->getKey(),
                'width' => 10,
                'height' => 5,
                'mockup_media_id' => null,
                'description' => 'برندینگ نمونه',
            ])->values()->all(),
        ]);

        // Simulate a supplier quote so the demo bundle has a price.
        foreach ($createdProducts as $index => $product) {
            if ($index >= 2) {
                break;
            }

            $inquiry = $product->inquiries()->first();

            if (! $inquiry) {
                continue;
            }

            $inquirySupplier = $inquiry->inquirySuppliers()->first();

            if (! $inquirySupplier) {
                continue;
            }

            (new SubmitInquiryAction)->execute($inquirySupplier, [
                'price' => 100000 + ($index * 50000),
                'lead_time_days' => 5 + $index,
            ]);
        }
    }
}
