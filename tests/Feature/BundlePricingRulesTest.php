<?php

namespace Tests\Feature;

use App\Actions\Bundle\CreateBundleAction;
use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Actions\Bundle\UpdateBundleAction;
use App\Actions\Inquiry\PreviewInquirySalePriceAction;
use App\Actions\Inquiry\SaveSupplierQuoteAction;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Models\UnitOfMeasure;
use App\Support\BundlePricingCalculator;
use App\Support\ExchangeRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BundlePricingRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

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

    protected function makeBundle(array $bom, array $brandings = [], string $type = 'odm'): Bundle
    {
        return (new CreateBundleAction)->execute([
            'name' => 'Bundle '.Str::random(4),
            'bundle_type' => $type,
            'bom' => $bom,
            'brandings' => $brandings,
        ]);
    }

    public function test_bundle_base_price_includes_sub_nodes_but_excludes_optional_brandings(): void
    {
        $supplier = $this->makeSupplier();
        $a = $this->makeVariation();
        $b = $this->makeVariation();
        $c = $this->makeVariation();

        $this->priceProduct($a, $supplier, 1000000); // 1.00
        $this->priceProduct($b, $supplier, 2000000); // 2.00
        $this->priceProduct($c, $supplier, 3000000); // 3.00

        $bundle = $this->makeBundle(
            [['product_id' => $a->id, 'quantity' => 1, 'children' => [
                ['product_id' => $b->id, 'quantity' => 1],
            ]]],
            [['product_id' => $c->id]],
        );

        // Base = A (1) + B (2) = 3.00; branding C is optional and excluded.
        $this->assertSame('3.00', $bundle->fresh()->supply_price_dollar);
        $this->assertSame('3000000.00', $bundle->fresh()->price);

        $brandings = (new BundlePricingCalculator)->brandingNodes($bundle->fresh());
        $this->assertCount(1, $brandings);
        $this->assertSame(3.0, $brandings[0]['supply_price_dollar']);
        $this->assertFalse($brandings[0]['included_in_base_price']);
        $this->assertTrue($brandings[0]['optional']);
    }

    public function test_bundle_loses_supply_price_when_any_node_unpriced(): void
    {
        $supplier = $this->makeSupplier();
        $a = $this->makeVariation();
        $b = $this->makeVariation();

        $this->priceProduct($a, $supplier, 1000000);
        $this->priceProduct($b, $supplier, 2000000);

        $bundle = $this->makeBundle([
            ['product_id' => $a->id, 'quantity' => 1],
            ['product_id' => $b->id, 'quantity' => 1],
        ]);

        $this->assertSame('3.00', $bundle->fresh()->supply_price_dollar);

        // B can no longer supply -> bundle loses its supply price.
        SupplierQuote::where('product_id', $b->id)->update([
            'can_supply' => false,
            'offered_price' => null,
            'offered_price_dollar' => null,
        ]);
        $b->suppliers()->updateExistingPivot($supplier->id, [
            'inquiries_enabled' => false,
            'last_quoted_price' => null,
            'last_quoted_price_dollar' => null,
        ]);

        (new RecalculateBundlePriceAction)->execute($bundle);

        $bundle->refresh();
        $this->assertNull($bundle->supply_price_dollar);
        $this->assertNull($bundle->price);
        $this->assertFalse($bundle->is_sellable);
    }

    public function test_bundle_is_sellable_only_when_all_conditions_met(): void
    {
        $supplier = $this->makeSupplier();
        $product = $this->makeVariation();
        $this->priceProduct($product, $supplier, 1000000); // chosen supplier, 1.00

        $bundle = $this->makeBundle([['product_id' => $product->id, 'quantity' => 2]]);

        // No sale price and no operation details -> not sellable.
        $this->assertFalse($bundle->fresh()->is_sellable);

        $inquiry = Inquiry::where('product_id', $product->id)->firstOrFail();
        $inquiry->update(['sale_price_dollar' => 1.5]);

        (new RecalculateBundlePriceAction)->execute($bundle);
        $bundle->refresh();

        // sale = 2 * 1.50 = 3.00; margin = (3 - 2) / 3 = 33.33; still not sellable.
        $this->assertSame('3.00', $bundle->sale_price_dollar);
        $this->assertSame('33.33', $bundle->profit_margin);
        $this->assertFalse($bundle->is_sellable);

        // Operation details present -> sellable, extra fees applied on top.
        $bundle->update(['assemble_time' => 30, 'extra_fees' => 10]);
        (new RecalculateBundlePriceAction)->execute($bundle);
        $bundle->refresh();

        $this->assertTrue($bundle->is_sellable);
        $this->assertSame('3.00', $bundle->sale_price_dollar); // pure sale
        $this->assertSame('3.30', $bundle->bundle_price_dollar); // 3.00 + 10%
        $this->assertSame('3300000.00', $bundle->bundle_price);
        $this->assertSame('33.33', $bundle->profit_margin); // fee excluded from margin
        $this->assertSame(300000.0, $bundle->extraFeesAmount());
    }

    public function test_removing_product_disables_inquiry_when_unused_elsewhere(): void
    {
        $supplier = $this->makeSupplier();
        $product = $this->makeVariation();
        $this->priceProduct($product, $supplier, 1000000);

        $bundle = $this->makeBundle([['product_id' => $product->id, 'quantity' => 1]]);
        $inquiry = Inquiry::where('product_id', $product->id)->firstOrFail();

        (new UpdateBundleAction)->execute($bundle, ['bom' => []]);

        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'cancelled']);
    }

    public function test_removing_product_keeps_inquiry_when_used_in_another_bundle(): void
    {
        $supplier = $this->makeSupplier();
        $product = $this->makeVariation();
        $this->priceProduct($product, $supplier, 1000000);

        $bundleA = $this->makeBundle([['product_id' => $product->id, 'quantity' => 1]]);
        $this->makeBundle([['product_id' => $product->id, 'quantity' => 1]]);
        $inquiry = Inquiry::where('product_id', $product->id)->firstOrFail();

        (new UpdateBundleAction)->execute($bundleA, ['bom' => []]);

        $this->assertDatabaseMissing('inquiries', ['id' => $inquiry->id, 'status' => 'cancelled']);
    }

    public function test_readding_product_revives_cancelled_inquiry(): void
    {
        $supplier = $this->makeSupplier();
        $product = $this->makeVariation();
        $this->priceProduct($product, $supplier, 1000000);

        $bundle = $this->makeBundle([['product_id' => $product->id, 'quantity' => 1]]);
        $inquiry = Inquiry::where('product_id', $product->id)->firstOrFail();

        (new UpdateBundleAction)->execute($bundle, ['bom' => []]);
        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'cancelled']);

        (new UpdateBundleAction)->execute($bundle, [
            'bom' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);

        $inquiry->refresh();
        $this->assertNotSame('cancelled', $inquiry->status->value);
        $this->assertSame(1, Inquiry::where('product_id', $product->id)->count());
    }

    public function test_preview_includes_branding_bundles(): void
    {
        $supplier = $this->makeSupplier();
        $product = $this->makeVariation();
        $this->priceProduct($product, $supplier, 1000000);

        $bundle = $this->makeBundle([], [['product_id' => $product->id]]);
        $inquiry = Inquiry::where('product_id', $product->id)->firstOrFail();

        $preview = (new PreviewInquirySalePriceAction)->execute($inquiry, 1500000);

        $this->assertCount(1, $preview);
        $this->assertSame($bundle->id, $preview[0]['bundle_id']);
    }

    public function test_products_listing_includes_bundles_count(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier();
        $product = $this->makeVariation();
        $this->priceProduct($product, $supplier, 1000000);

        $this->makeBundle([['product_id' => $product->id, 'quantity' => 1]]);
        $this->makeBundle([['product_id' => $product->id, 'quantity' => 1]]);

        $this->getJson('/admin/sale-pricing/products')
            ->assertOk()
            ->assertJsonPath('data.0.product_id', $product->id)
            ->assertJsonPath('data.0.bundles_count', 2);
    }

    public function test_bundle_listing_exposes_products_count_and_need_sale_review(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier();
        $a = $this->makeVariation();
        $b = $this->makeVariation();
        $c = $this->makeVariation();
        $alt = $this->makeVariation();

        $this->priceProduct($a, $supplier, 1000000);
        $this->priceProduct($b, $supplier, 2000000);
        $this->priceProduct($c, $supplier, 3000000);

        $bundle = $this->makeBundle(
            [['product_id' => $a->id, 'quantity' => 1, 'change_type' => 'alternative', 'alternatives' => [['product_id' => $alt->id]], 'children' => [
                ['product_id' => $b->id, 'quantity' => 1],
            ]]],
            [['product_id' => $c->id]],
        );

        // A (node) + B (subnode) + C (branding) + alt (alternative) = 4
        $this->getJson('/admin/sale-pricing/bundles')
            ->assertOk()
            ->assertJsonPath('data.0.id', $bundle->id)
            ->assertJsonPath('data.0.products_count', 4)
            ->assertJsonPath('data.0.need_sale_review', false);

        Inquiry::where('product_id', $a->id)->update(['need_sale_review' => true]);

        $this->getJson('/admin/sale-pricing/bundles')
            ->assertOk()
            ->assertJsonPath('data.0.need_sale_review', true);
    }

    public function test_bundle_detail_exposes_inquiry_id_bundles_count_and_identity_fields(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier();
        $product = $this->makeVariation();
        $this->priceProduct($product, $supplier, 1000000);

        $bundle = $this->makeBundle([['product_id' => $product->id, 'quantity' => 1]]);
        $inquiry = Inquiry::where('product_id', $product->id)->firstOrFail();

        $this->getJson("/admin/sale-pricing/bundles/{$bundle->id}")
            ->assertOk()
            ->assertJsonPath('data.featured_image', null)
            ->assertJsonPath('data.extra_fees', null)
            ->assertJsonPath('data.nodes.0.inquiry_id', $inquiry->id)
            ->assertJsonPath('data.nodes.0.bundles_count', 1);
    }

    public function test_branding_supply_change_does_not_change_base_price_but_updates_branding_node(): void
    {
        $supplier = $this->makeSupplier();
        $bom = $this->makeVariation();
        $branding = $this->makeVariation();
        $uom = UnitOfMeasure::create(['name' => 'Count', 'symbol' => 'تعداد']);

        $bundle = $this->makeBundle(
            [['product_id' => $bom->id, 'quantity' => 1]],
            [['product_id' => $branding->id]],
        );

        // BOM is priced; the branding has no chosen supplier yet -> base is still 1.00.
        $this->priceProduct($bom, $supplier, 1000000);
        (new RecalculateBundlePriceAction)->execute($bundle);
        $this->assertSame('1.00', $bundle->fresh()->supply_price_dollar);

        // Choosing + quoting a supplier for the BRANDING updates the branding node only.
        $this->priceProduct($branding, $supplier, 2000000);
        $inquiry = Inquiry::where('product_id', $branding->id)->firstOrFail();

        (new SaveSupplierQuoteAction)->execute($inquiry, $supplier, [
            'can_supply' => true,
            'offered_price' => 2000000,
            'unit_of_measure_id' => $uom->id,
            'lead_time_ranges' => [['normal_days' => 3, 'vip_days' => 1]],
            'price_ttl' => '1405/06/15',
        ]);

        $this->assertSame('1.00', $bundle->fresh()->supply_price_dollar);

        $brandings = (new BundlePricingCalculator)->brandingNodes($bundle->fresh());
        $this->assertSame(2.0, $brandings[0]['supply_price_dollar']);
    }

    public function test_nodes_show_parent_name_and_alternative_badge(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier();
        $a = $this->makeVariation();
        $alt = $this->makeVariation();
        $this->priceProduct($a, $supplier, 1000000);

        $bundle = $this->makeBundle([
            ['product_id' => $a->id, 'quantity' => 1, 'change_type' => 'alternative', 'alternatives' => [['product_id' => $alt->id]]],
        ]);

        $this->getJson("/admin/sale-pricing/bundles/{$bundle->id}")
            ->assertOk()
            // Base node name = parent product name + child name.
            ->assertJsonPath('data.nodes.0.name', $a->parent->name.' - '.$a->name)
            ->assertJsonPath('data.nodes.0.change_type', 'alternative')
            ->assertJsonPath('data.nodes.0.included_in_base_price', true)
            // Alternative is listed separately with the جایگزین badge.
            ->assertJsonPath('data.alternatives.0.badge', 'جایگزین')
            ->assertJsonPath('data.alternatives.0.product_id', $alt->id)
            ->assertJsonPath('data.alternatives.0.included_in_base_price', false);
    }

    public function test_simulate_endpoint_applies_alternatives_and_brandings(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier();
        $a = $this->makeVariation();
        $b = $this->makeVariation();
        $c = $this->makeVariation();
        $this->priceProduct($a, $supplier, 1000000); // supply 1.00
        $this->priceProduct($b, $supplier, 2000000); // supply 2.00
        $this->priceProduct($c, $supplier, 3000000); // supply 3.00

        $bundle = $this->makeBundle(
            [[
                'product_id' => $a->id,
                'quantity' => 1,
                'change_type' => 'alternative',
                'alternatives' => [['product_id' => $b->id, 'quantity' => 1]],
            ]],
            [['product_id' => $c->id]],
            'oem',
        );

        foreach ([[$a, 1500000], [$b, 2500000], [$c, 3500000]] as [$product, $saleRial]) {
            $inquiry = Inquiry::where('product_id', $product->id)->firstOrFail();
            $inquiry->update(['sale_price_dollar' => ExchangeRate::rialToDollar($saleRial)]);
        }

        $bundle->update([
            'moq' => ['level_one' => 10, 'level_two' => 50, 'level_three' => 100],
            'minimum_order_quantity' => 10,
            'extra_fees' => 10,
            'assemble_time' => 30,
        ]);
        (new RecalculateBundlePriceAction)->execute($bundle);

        $bomItem = $bundle->bomItems()->firstOrFail();
        $branding = $bundle->brandings()->firstOrFail();

        // Base: A only -> sale 1.50, bundle 1.65, margin 33.33.
        $this->getJson("/admin/sale-pricing/bundles/{$bundle->id}")
            ->assertOk()
            ->assertJsonPath('data.sale_price.dollar', 1.5)
            ->assertJsonPath('data.bundle_price.dollar', 1.65)
            ->assertJsonPath('data.profit_margin', 33.33)
            ->assertJsonCount(1, 'data.nodes')
            ->assertJsonCount(1, 'data.brandings')
            ->assertJsonCount(1, 'data.alternatives');

        // Alternative B selected -> sale 2.50, bundle 2.75, margin 20, MOQ level_two.
        $this->postJson("/admin/sale-pricing/bundles/{$bundle->id}/simulate", [
            'alternatives' => [['bundle_bom_item_id' => $bomItem->id, 'product_id' => $b->id]],
        ])
            ->assertOk()
            ->assertJsonPath('data.sale_price.dollar', 2.5)
            ->assertJsonPath('data.bundle_price.dollar', 2.75)
            ->assertJsonPath('data.profit_margin', 20)
            ->assertJsonPath('data.required_moq', 50);

        // Branding C included -> sale 1.50 + 3.50 = 5.00, bundle 5.50, margin 20.
        $this->postJson("/admin/sale-pricing/bundles/{$bundle->id}/simulate", [
            'branding' => [['bundle_branding_id' => $branding->id, 'needed' => true]],
        ])
            ->assertOk()
            ->assertJsonPath('data.sale_price.dollar', 5)
            ->assertJsonPath('data.bundle_price.dollar', 5.5)
            ->assertJsonPath('data.profit_margin', 20);

        // Both -> sale 2.50 + 3.50 = 6.00, bundle 6.60, margin 16.67.
        $this->postJson("/admin/sale-pricing/bundles/{$bundle->id}/simulate", [
            'alternatives' => [['bundle_bom_item_id' => $bomItem->id, 'product_id' => $b->id]],
            'branding' => [['bundle_branding_id' => $branding->id, 'needed' => true]],
        ])
            ->assertOk()
            ->assertJsonPath('data.sale_price.dollar', 6)
            ->assertJsonPath('data.bundle_price.dollar', 6.6)
            ->assertJsonPath('data.profit_margin', 16.67);
    }

    public function test_custom_design_is_always_included_and_raises_moq(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier();
        $a = $this->makeVariation();
        $c = $this->makeVariation();
        $this->priceProduct($a, $supplier, 1000000);
        $this->priceProduct($c, $supplier, 5000000);

        $bundle = $this->makeBundle([
            ['product_id' => $a->id, 'quantity' => 1],
            ['product_id' => $c->id, 'quantity' => 1, 'change_type' => 'custom_design'],
        ], [], 'oem');

        foreach ([[$a, 1500000], [$c, 5000000]] as [$product, $saleRial]) {
            $inquiry = Inquiry::where('product_id', $product->id)->firstOrFail();
            $inquiry->update(['sale_price_dollar' => ExchangeRate::rialToDollar($saleRial)]);
        }

        $bundle->update([
            'moq' => ['level_one' => 10, 'level_two' => 50, 'level_three' => 100],
            'minimum_order_quantity' => 10,
            'extra_fees' => 0,
            'assemble_time' => 30,
        ]);
        (new RecalculateBundlePriceAction)->execute($bundle);

        $designItem = $bundle->bomItems()->where('change_type', 'custom_design')->firstOrFail();

        // Base includes custom design: sale 1.50 + 5.00 = 6.50.
        $this->getJson("/admin/sale-pricing/bundles/{$bundle->id}")
            ->assertOk()
            ->assertJsonPath('data.sale_price.dollar', 6.5)
            ->assertJsonPath('data.nodes.1.is_custom_design', true)
            ->assertJsonPath('data.nodes.1.badge', 'طراحی اختصاصی');

        // Custom design needed raises MOQ to level_three; price unchanged.
        $this->postJson("/admin/sale-pricing/bundles/{$bundle->id}/simulate", [
            'custom_design' => [['bundle_bom_item_id' => $designItem->id, 'needed' => true]],
        ])
            ->assertOk()
            ->assertJsonPath('data.sale_price.dollar', 6.5)
            ->assertJsonPath('data.required_moq', 100);
    }
}
