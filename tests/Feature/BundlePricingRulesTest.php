<?php

namespace Tests\Feature;

use App\Actions\Bundle\CreateBundleAction;
use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Actions\Bundle\UpdateBundleAction;
use App\Actions\Inquiry\PreviewInquirySalePriceAction;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Support\ExchangeRate;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BundlePricingRulesTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        config(['pricing.dollar_to_toman' => 100000]);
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
        return Supplier::create(['name' => 'Supplier', 'status' => 'approved', 'is_active' => true]);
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

    protected function priceProduct(Product $product, Supplier $supplier, float $toman): void
    {
        $product->suppliers()->syncWithoutDetaching([
            $supplier->id => ['is_primary' => true, 'inquiries_enabled' => true],
        ]);

        $product->suppliers()->updateExistingPivot($supplier->id, [
            'last_quoted_price' => $toman,
            'last_quoted_price_dollar' => ExchangeRate::tomanToDollar($toman),
        ]);

        SupplierQuote::create([
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'can_supply' => true,
            'offered_price' => $toman,
            'offered_price_dollar' => ExchangeRate::tomanToDollar($toman),
            'submitted_at' => now(),
        ]);
    }

    protected function makeBundle(array $bom, array $brandings = []): Bundle
    {
        return (new CreateBundleAction)->execute([
            'name' => 'Bundle '.Str::random(4),
            'bundle_type' => 'odm',
            'bom' => $bom,
            'brandings' => $brandings,
        ]);
    }

    public function test_bundle_price_includes_sub_nodes_and_brandings(): void
    {
        $supplier = $this->makeSupplier();
        $a = $this->makeVariation();
        $b = $this->makeVariation();
        $c = $this->makeVariation();

        $this->priceProduct($a, $supplier, 100000); // 1.00
        $this->priceProduct($b, $supplier, 200000); // 2.00
        $this->priceProduct($c, $supplier, 300000); // 3.00

        $bundle = $this->makeBundle(
            [['product_id' => $a->id, 'quantity' => 1, 'children' => [
                ['product_id' => $b->id, 'quantity' => 1],
            ]]],
            [['product_id' => $c->id]],
        );

        // 1 + 2 + 3 = 6.00
        $this->assertSame('6.00', $bundle->fresh()->supply_price_dollar);
        $this->assertSame('600000.00', $bundle->fresh()->price);
    }

    public function test_bundle_loses_supply_price_when_any_node_unpriced(): void
    {
        $supplier = $this->makeSupplier();
        $a = $this->makeVariation();
        $b = $this->makeVariation();

        $this->priceProduct($a, $supplier, 100000);
        $this->priceProduct($b, $supplier, 200000);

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
        $this->priceProduct($product, $supplier, 100000); // chosen supplier, 1.00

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
        $this->assertSame('3.30', $bundle->sale_price_dollar); // 3.00 + 10%
        $this->assertSame('330000.00', $bundle->sale_price);
        $this->assertSame('33.33', $bundle->profit_margin); // fee excluded from margin
        $this->assertSame(30000.0, $bundle->extraFeesAmount());
    }

    public function test_removing_product_disables_inquiry_when_unused_elsewhere(): void
    {
        $supplier = $this->makeSupplier();
        $product = $this->makeVariation();
        $this->priceProduct($product, $supplier, 100000);

        $bundle = $this->makeBundle([['product_id' => $product->id, 'quantity' => 1]]);
        $inquiry = Inquiry::where('product_id', $product->id)->firstOrFail();

        (new UpdateBundleAction)->execute($bundle, ['bom' => []]);

        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'cancelled']);
    }

    public function test_removing_product_keeps_inquiry_when_used_in_another_bundle(): void
    {
        $supplier = $this->makeSupplier();
        $product = $this->makeVariation();
        $this->priceProduct($product, $supplier, 100000);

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
        $this->priceProduct($product, $supplier, 100000);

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
        $this->priceProduct($product, $supplier, 100000);

        $bundle = $this->makeBundle([], [['product_id' => $product->id]]);
        $inquiry = Inquiry::where('product_id', $product->id)->firstOrFail();

        $preview = (new PreviewInquirySalePriceAction)->execute($inquiry, 150000);

        $this->assertCount(1, $preview);
        $this->assertSame($bundle->id, $preview[0]['bundle_id']);
    }

    public function test_products_listing_includes_bundles_count(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier();
        $product = $this->makeVariation();
        $this->priceProduct($product, $supplier, 100000);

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

        $this->priceProduct($a, $supplier, 100000);
        $this->priceProduct($b, $supplier, 200000);
        $this->priceProduct($c, $supplier, 300000);

        $bundle = $this->makeBundle(
            [['product_id' => $a->id, 'quantity' => 1, 'alternatives' => [['product_id' => $alt->id]], 'children' => [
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
        $this->priceProduct($product, $supplier, 100000);

        $bundle = $this->makeBundle([['product_id' => $product->id, 'quantity' => 1]]);
        $inquiry = Inquiry::where('product_id', $product->id)->firstOrFail();

        $this->getJson("/admin/sale-pricing/bundles/{$bundle->id}")
            ->assertOk()
            ->assertJsonPath('bundle.featured_image', null)
            ->assertJsonPath('bundle.extra_fees', null)
            ->assertJsonPath('bundle.products.0.inquiry_id', $inquiry->id)
            ->assertJsonPath('bundle.products.0.bundles_count', 1);
    }
}
