<?php

namespace Tests\Feature;

use App\Actions\Bundle\CreateBundleAction;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Category;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Models\UnitOfMeasure;
use App\Support\ExchangeRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SalePricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Pin the exchange rate so expectations are deterministic.
        config(['pricing.dollar_to_rial' => 1000000]);
    }

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Actor',
            'last_name' => 'Admin',
            'email' => 'actor@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeSupplier(): Supplier
    {
        return Supplier::create(['name' => 'Supplier', 'status' => 'approved', 'is_active' => true, 'is_profile_completed' => true]);
    }

    protected function makeVariation(): Product
    {
        $parent = Product::create(['name' => 'Parent', 'slug' => 'parent-'.Str::random(4)]);

        return Product::create([
            'name' => 'Red',
            'slug' => 'parent-red-'.Str::random(4),
            'parent_id' => $parent->id,
        ]);
    }

    protected function makeUom(): UnitOfMeasure
    {
        return UnitOfMeasure::create(['name' => 'Count', 'symbol' => 'تعداد']);
    }

    protected function makeInquiry(Product $product, array $supplierIds = []): Inquiry
    {
        $inquiry = Inquiry::create([
            'product_id' => $product->id,
            'request_code' => Inquiry::generateRequestCode(),
            'status' => 'supplier_assignment',
        ]);

        foreach ($supplierIds as $supplierId) {
            $product->suppliers()->syncWithoutDetaching([
                $supplierId => ['is_primary' => false, 'inquiries_enabled' => true],
            ]);
        }

        return $inquiry;
    }

    protected function pricingPayload(UnitOfMeasure $uom, float $price): array
    {
        return [
            'can_supply' => true,
            'offered_price' => $price,
            'unit_of_measure_id' => $uom->id,
            'lead_time_ranges' => [
                ['max_quantity' => 100, 'normal_days' => 7, 'vip_days' => 3],
            ],
            'price_ttl' => '1405/06/15',
        ];
    }

    protected function pricingUrl(Inquiry $inquiry, Supplier $supplier): string
    {
        return "/admin/inquiries/{$inquiry->id}/suppliers/{$supplier->id}/pricing";
    }

    protected function makeBundle(Product $product, int $quantity = 1): Bundle
    {
        return (new CreateBundleAction)->execute([
            'name' => 'Bundle '.Str::random(4),
            'bundle_type' => 'odm',
            'bom' => [['product_id' => $product->id, 'quantity' => $quantity]],
        ]);
    }

    public function test_supply_quote_stores_dollar_price(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeVariation();
        $supplier = $this->makeSupplier();
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 2500000))
            ->assertOk();

        $this->assertDatabaseHas('supplier_quotes', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'offered_price' => 2500000,
            'offered_price_dollar' => 2.5,
        ]);

        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'last_quoted_price_dollar' => 2.5,
        ]);
    }

    public function test_saving_sale_price_stores_both_currencies_and_recalculates_bundles(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeVariation();
        $supplier = $this->makeSupplier();
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        // Supply: 1,000,000 rial => 1.00 dollar.
        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 1000000))->assertOk();

        // Choose the supplier: bundle supply price requires a chosen supplier.
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplier->id])->assertOk();

        $bundle = $this->makeBundle($product, 2);

        // Supply = 2 * 1.00 = 2.00; no explicit sale price yet => sale is null.
        $this->assertSame('2.00', $bundle->fresh()->supply_price_dollar);
        $this->assertNull($bundle->fresh()->sale_price_dollar);

        // Sale: 1,500,000 rial => 1.50 dollar.
        $this->putJson("/admin/inquiries/{$inquiry->id}/sale-price", ['price_rial' => 1500000])
            ->assertOk();

        $this->assertDatabaseHas('inquiries', [
            'id' => $inquiry->id,
            'sale_price_rial' => 1500000,
            'sale_price_dollar' => 1.5,
        ]);

        $bundle->refresh();

        // Sale = 2 * 1.50 = 3.00; margin = (3 - 2) / 3 * 100 = 33.33.
        $this->assertSame('3.00', $bundle->sale_price_dollar);
        $this->assertSame('33.33', $bundle->profit_margin);
        $this->assertSame('2000000.00', $bundle->price);
        $this->assertSame('3000000.00', $bundle->sale_price);
    }

    public function test_preview_returns_current_and_after_bundle_pricing(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeVariation();
        $supplier = $this->makeSupplier();
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 1000000))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplier->id])->assertOk();

        $bundle = $this->makeBundle($product, 2);

        $this->postJson("/admin/inquiries/{$inquiry->id}/sale-price/preview", ['price_rial' => 1500000])
            ->assertOk()
            ->assertJsonPath('data.price_dollar', 1.5)
            ->assertJsonPath('data.bundles.0.bundle_id', $bundle->id)
            ->assertJsonPath('data.bundles.0.role', 'main')
            ->assertJsonPath('data.bundles.0.included_in_base_price', true)
            // Preview bypasses the completeness gate -> numbers are never null.
            ->assertJsonPath('data.bundles.0.current.profit_margin', 0)
            ->assertJsonPath('data.bundles.0.current.bundle_price_rial', 0)
            ->assertJsonPath('data.bundles.0.after.profit_margin', 33.33)
            ->assertJsonPath('data.bundles.0.after.bundle_price_rial', 3000000);

        // Preview must not persist anything.
        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'sale_price_dollar' => null]);
    }

    public function test_preview_simulates_alternative_selection(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier();
        $a = $this->makeVariation();
        $b = $this->makeVariation();
        $c = $this->makeVariation();
        $this->priceProduct($a, $supplier, 1000000);
        $this->priceProduct($b, $supplier, 2000000);
        $this->priceProduct($c, $supplier, 3000000);

        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Bundle '.Str::random(4),
            'bundle_type' => 'oem',
            'bom' => [[
                'product_id' => $a->id,
                'quantity' => 1,
                'change_type' => 'alternative',
                'alternatives' => [['product_id' => $b->id, 'quantity' => 1]],
            ]],
            'brandings' => [['product_id' => $c->id]],
        ]);

        foreach ([[$a, 1500000], [$b, 2500000], [$c, 3500000]] as [$product, $saleRial]) {
            $inquiry = Inquiry::where('product_id', $product->id)->firstOrFail();
            $inquiry->update(['sale_price_dollar' => ExchangeRate::rialToDollar($saleRial)]);
        }

        $inquiryB = Inquiry::where('product_id', $b->id)->firstOrFail();

        $this->postJson("/admin/inquiries/{$inquiryB->id}/sale-price/preview", ['price_rial' => 3000000])
            ->assertOk()
            ->assertJsonPath('data.bundles.0.bundle_id', $bundle->id)
            ->assertJsonPath('data.bundles.0.role', 'alternative')
            ->assertJsonPath('data.bundles.0.included_in_base_price', false)
            ->assertJsonPath('data.bundles.0.current.bundle_price_rial', 2500000)
            ->assertJsonPath('data.bundles.0.current.profit_margin', 20)
            ->assertJsonPath('data.bundles.0.after.bundle_price_rial', 3000000)
            ->assertJsonPath('data.bundles.0.after.profit_margin', 33.33);
    }

    public function test_preview_simulates_branding_inclusion(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier();
        $a = $this->makeVariation();
        $b = $this->makeVariation();
        $c = $this->makeVariation();
        $this->priceProduct($a, $supplier, 1000000);
        $this->priceProduct($b, $supplier, 2000000);
        $this->priceProduct($c, $supplier, 3000000);

        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Bundle '.Str::random(4),
            'bundle_type' => 'oem',
            'bom' => [[
                'product_id' => $a->id,
                'quantity' => 1,
                'change_type' => 'alternative',
                'alternatives' => [['product_id' => $b->id, 'quantity' => 1]],
            ]],
            'brandings' => [['product_id' => $c->id]],
        ]);

        foreach ([[$a, 1500000], [$b, 2500000], [$c, 3500000]] as [$product, $saleRial]) {
            $inquiry = Inquiry::where('product_id', $product->id)->firstOrFail();
            $inquiry->update(['sale_price_dollar' => ExchangeRate::rialToDollar($saleRial)]);
        }

        $inquiryC = Inquiry::where('product_id', $c->id)->firstOrFail();

        $this->postJson("/admin/inquiries/{$inquiryC->id}/sale-price/preview", ['price_rial' => 4000000])
            ->assertOk()
            ->assertJsonPath('data.bundles.0.bundle_id', $bundle->id)
            ->assertJsonPath('data.bundles.0.role', 'branding')
            ->assertJsonPath('data.bundles.0.included_in_base_price', false)
            ->assertJsonPath('data.bundles.0.current.bundle_price_rial', 5000000)
            ->assertJsonPath('data.bundles.0.current.profit_margin', 20)
            ->assertJsonPath('data.bundles.0.after.bundle_price_rial', 5500000)
            ->assertJsonPath('data.bundles.0.after.profit_margin', 27.27);
    }

    public function test_save_sale_price_returns_branding_and_alternative_bundles(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier();
        $a = $this->makeVariation();
        $b = $this->makeVariation();
        $c = $this->makeVariation();
        $this->priceProduct($a, $supplier, 1000000);
        $this->priceProduct($b, $supplier, 2000000);
        $this->priceProduct($c, $supplier, 3000000);

        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Bundle '.Str::random(4),
            'bundle_type' => 'oem',
            'bom' => [[
                'product_id' => $a->id,
                'quantity' => 1,
                'change_type' => 'alternative',
                'alternatives' => [['product_id' => $b->id, 'quantity' => 1]],
            ]],
            'brandings' => [['product_id' => $c->id]],
        ]);

        foreach ([[$a, 1500000], [$b, 2500000], [$c, 3500000]] as [$product, $saleRial]) {
            $inquiry = Inquiry::where('product_id', $product->id)->firstOrFail();
            $inquiry->update(['sale_price_dollar' => ExchangeRate::rialToDollar($saleRial)]);
        }

        $inquiryC = Inquiry::where('product_id', $c->id)->firstOrFail();
        $this->putJson("/admin/inquiries/{$inquiryC->id}/sale-price", ['price_rial' => 4000000])
            ->assertOk()
            ->assertJsonPath('data.bundles.0.id', $bundle->id);

        $inquiryB = Inquiry::where('product_id', $b->id)->firstOrFail();
        $this->putJson("/admin/inquiries/{$inquiryB->id}/sale-price", ['price_rial' => 3000000])
            ->assertOk()
            ->assertJsonPath('data.bundles.0.id', $bundle->id);
    }

    public function test_bundle_sale_pricing_page_returns_products_and_totals(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeVariation();
        $supplier = $this->makeSupplier();
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 1000000))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplier->id])->assertOk();
        $this->putJson("/admin/inquiries/{$inquiry->id}/sale-price", ['price_rial' => 1500000])->assertOk();

        $bundle = $this->makeBundle($product, 1);

        $this->getJson("/admin/sale-pricing/bundles/{$bundle->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $bundle->id)
            ->assertJsonPath('data.supply_price.dollar', 1)
            ->assertJsonPath('data.sale_price.dollar', 1.5)
            ->assertJsonPath('data.profit_margin', 33.33)
            ->assertJsonPath('data.nodes.0.product_id', $product->id)
            ->assertJsonPath('data.nodes.0.supply_price.dollar', 1)
            ->assertJsonPath('data.nodes.0.sale_price.dollar', 1.5)
            ->assertJsonStructure([
                'data' => [
                    'supply_price' => ['dollar', 'rial'],
                    'sale_price' => ['dollar', 'rial'],
                    'bundle_price' => ['dollar', 'rial'],
                    'profit_margin',
                    'nodes',
                ],
            ]);
    }

    public function test_supply_change_flags_need_sale_review_and_sale_price_clears_it(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeVariation();
        $supplier = $this->makeSupplier();
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        // Choose the supplier, then clear the initial review flag with a sale price.
        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 1000000))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplier->id])->assertOk();
        $this->putJson("/admin/inquiries/{$inquiry->id}/sale-price", ['price_rial' => 1500000])->assertOk();
        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'need_sale_review' => false]);

        // A change to the CHOSEN supplier's price flags it again.
        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 1200000))->assertOk();
        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'need_sale_review' => true]);
    }

    public function test_changing_chosen_supplier_flags_need_sale_review(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeVariation();
        $supplierA = $this->makeSupplier();
        $supplierB = $this->makeSupplier();
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplierA->id, $supplierB->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplierA), $this->pricingPayload($uom, 1000000))->assertOk();
        $this->putJson($this->pricingUrl($inquiry, $supplierB), $this->pricingPayload($uom, 1200000))->assertOk();

        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplierA->id])->assertOk();
        $this->putJson("/admin/inquiries/{$inquiry->id}/sale-price", ['price_rial' => 1500000])->assertOk();
        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'need_sale_review' => false]);

        // Switching the chosen supplier flags it again.
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplierB->id])->assertOk();
        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'need_sale_review' => true]);
    }

    public function test_sale_pricing_products_resource_exposes_need_sale_review(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeVariation();
        $supplier = $this->makeSupplier();
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 1000000))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplier->id])->assertOk();

        $this->getJson('/admin/sale-pricing/products')
            ->assertOk()
            ->assertJsonPath('data.0.inquiry_id', $inquiry->id)
            ->assertJsonPath('data.0.name', $product->parent->name.' - '.$product->name)
            ->assertJsonPath('data.0.product.name', $product->parent->name.' - '.$product->name)
            ->assertJsonPath('data.0.need_sale_review', true);
    }

    public function test_products_listing_resolves_category_from_root_parent(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $cat = Category::create(['name' => 'Cat', 'slug' => 'cat-'.Str::random(4)]);
        $parent = Product::create(['name' => 'Parent', 'slug' => 'p-'.Str::random(4), 'category_id' => $cat->id]);
        $variation = Product::create(['name' => 'Red', 'slug' => 'r-'.Str::random(4), 'parent_id' => $parent->id]);
        $this->makeInquiry($variation);

        $this->getJson('/admin/sale-pricing/products')
            ->assertOk()
            ->assertJsonPath('data.0.product.category.id', $cat->id)
            ->assertJsonPath('data.0.product.category_path', 'Cat');
    }

    protected function priceProduct(Product $product, Supplier $supplier, float $rial): void
    {
        $product->suppliers()->syncWithoutDetaching([
            $supplier->id => ['is_primary' => true, 'inquiries_enabled' => true],
        ]);

        $product->suppliers()->updateExistingPivot($supplier->id, [
            'last_quoted_price' => $rial,
            'last_quoted_price_dollar' => ExchangeRate::rialToDollar($rial),
        ]);

        SupplierQuote::create([
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'can_supply' => true,
            'offered_price' => $rial,
            'offered_price_dollar' => ExchangeRate::rialToDollar($rial),
            'submitted_at' => now(),
        ]);
    }

    public function test_preview_ignores_unpriced_nodes(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier();
        $a = $this->makeVariation();
        $b = $this->makeVariation();
        $this->priceProduct($a, $supplier, 1000000); // supply 1.00
        $this->priceProduct($b, $supplier, 2000000); // supply 2.00, no sale yet

        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Bundle '.Str::random(4),
            'bundle_type' => 'odm',
            'bom' => [
                ['product_id' => $a->id, 'quantity' => 2],
                ['product_id' => $b->id, 'quantity' => 1],
            ],
        ]);

        $inquiry = Inquiry::where('product_id', $a->id)->firstOrFail();

        // Only product A gets a proposed sale price; B is still unpriced and is
        // ignored (no negative/distorted margin).
        $this->postJson("/admin/inquiries/{$inquiry->id}/sale-price/preview", ['price_rial' => 1500000])
            ->assertOk()
            ->assertJsonPath('data.bundles.0.bundle_id', $bundle->id)
            // sale = 1.50×2 = 3.00; cost = 1.00×2 = 2.00 (B ignored) -> 33.33%
            ->assertJsonPath('data.bundles.0.after.profit_margin', 33.33)
            ->assertJsonPath('data.bundles.0.after.bundle_price_rial', 3000000);
    }
}
