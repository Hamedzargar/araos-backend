<?php

namespace Database\Seeders;

use App\Actions\Bundle\CreateBundleAction;
use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Actions\Product\AssignProductSuppliersAction;
use App\Actions\Product\CreateProductAction;
use App\Enums\InquiryStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\UnitOfMeasure;
use App\Support\ExchangeRate;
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
        $createdVariations = [];

        foreach ($products as $productData) {
            $suppliers = $productData['suppliers'] ?? [];
            unset($productData['suppliers']);

            $product = (new CreateProductAction)->execute($productData);

            if (! empty($suppliers)) {
                (new AssignProductSuppliersAction)->execute($product, $suppliers);
            }

            $createdProducts[] = $product;

            // Bundles only accept variations, so give every demo product one.
            $variation = (new CreateProductAction)->execute([
                'name' => 'پیش‌فرض',
                'slug' => $product->slug.'-default',
                'product_type' => $product->product_type->value,
                'parent_id' => $product->getKey(),
                'is_active' => true,
                'brand_id' => $product->brand_id,
                'unit_of_measure_id' => $product->unit_of_measure_id,
            ]);

            // Sourcing is per variation, so mirror the suppliers onto it.
            if (! empty($suppliers)) {
                (new AssignProductSuppliersAction)->execute($variation, $suppliers);
            }

            $createdVariations[] = $variation;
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
            'bom' => [
                [
                    'product_id' => $createdVariations[0]->getKey(),
                    'quantity' => 1,
                    'check_mode' => 'mandatory',
                    'is_changeable' => false,
                    'change_type' => null,
                    'alternatives' => null,
                    'children' => [
                        [
                            'product_id' => $createdVariations[1]->getKey(),
                            'quantity' => 1,
                            'check_mode' => 'normal',
                            'is_changeable' => true,
                            'change_type' => 'alternative',
                            'alternatives' => [[
                                'product_id' => $createdVariations[2]->getKey(),
                                'quantity' => 1,
                            ]],
                            'children' => [],
                        ],
                    ],
                ],
                [
                    'product_id' => $createdVariations[3]->getKey(),
                    'quantity' => 1,
                    'check_mode' => 'normal',
                    'is_changeable' => true,
                    'change_type' => 'custom_design',
                    'alternatives' => null,
                    'children' => [],
                ],
            ],
            'brandings' => [
                [
                    'product_id' => $createdVariations[0]->getKey(),
                    'width' => 10,
                    'height' => 5,
                    'mockup_media_id' => null,
                    'description' => 'برندینگ نمونه ۱',
                ],
                [
                    'product_id' => $createdVariations[3]->getKey(),
                    'width' => 12,
                    'height' => 6,
                    'mockup_media_id' => null,
                    'description' => 'برندینگ نمونه ۲',
                ],
            ],
        ]);

        // Complete the sourcing + sale flow for the bundle's variations so the
        // bundle becomes sellable: supply price on the variation and a sale
        // price on its inquiry, then finish the operation step.
        foreach ($createdVariations as $index => $variation) {
            $supplyToman = 100000 + ($index * 50000);
            $saleToman = (int) round($supplyToman * 1.6);

            $variation->suppliers()->updateExistingPivot($primarySupplier->getKey(), [
                'last_quoted_price' => $supplyToman,
                'last_quoted_price_dollar' => ExchangeRate::tomanToDollar($supplyToman),
                'last_quoted_at' => now(),
            ]);

            $inquiry = Inquiry::where('product_id', $variation->getKey())->latest('id')->first();

            if ($inquiry) {
                $inquiry->update([
                    'status' => InquiryStatus::Approved->value,
                    'sale_price_toman' => $saleToman,
                    'sale_price_dollar' => ExchangeRate::tomanToDollar($saleToman),
                    'sale_price_set_at' => now(),
                    'need_sale_review' => false,
                ]);
            }
        }

        $bundle->update([
            'assemble_time' => 60,
            'extra_fees' => 8,
        ]);

        (new RecalculateBundlePriceAction)->execute($bundle);
    }
}
