<?php

namespace Tests\Feature;

use App\Actions\Bundle\CreateBundleAction;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\BundleCategory;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Support\ExchangeRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OperationBundleTest extends TestCase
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

    protected function makeBundle(array $bom): Bundle
    {
        return (new CreateBundleAction)->execute([
            'name' => 'Bundle '.Str::random(4),
            'bundle_type' => 'odm',
            'bom' => $bom,
        ]);
    }

    public function test_operation_bundle_listing_show_and_update(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier();
        $product = $this->makeVariation();
        $this->priceProduct($product, $supplier, 1000000);

        $bundle = $this->makeBundle([['product_id' => $product->id, 'quantity' => 1]]);

        // Listing: pending until assemble_time + extra_fees are set.
        $this->getJson('/admin/operation/bundles')
            ->assertOk()
            ->assertJsonPath('data.0.id', $bundle->id)
            ->assertJsonPath('data.0.bundle_type', 'odm')
            ->assertJsonPath('data.0.status', 'pending');

        // Show.
        $this->getJson("/admin/operation/bundles/{$bundle->id}")
            ->assertOk()
            ->assertJsonPath('bundle.status', 'pending')
            ->assertJsonPath('bundle.process_time', 1)
            ->assertJsonPath('bundle.extra_fees_amount', null)
            ->assertJsonPath('bundle.supply_price.rial', 1000000)
            ->assertJsonStructure(['bundle' => ['site_description', 'sale_description', 'featured_image']]);

        // Update.
        $this->putJson("/admin/operation/bundles/{$bundle->id}", [
            'assemble_time' => 30,
            'extra_fees' => 12,
            'operation_description' => 'توضیحات عملیات',
        ])->assertOk()
            ->assertJsonPath('bundle.status', 'completed')
            ->assertJsonPath('bundle.assemble_time', 30)
            ->assertJsonPath('bundle.extra_fees', 12)
            ->assertJsonPath('bundle.operation_description', 'توضیحات عملیات')
            // No sale price yet -> the fee portion cannot be derived.
            ->assertJsonPath('bundle.extra_fees_amount', null);

        // Listing now shows completed.
        $this->getJson('/admin/operation/bundles?status=completed')
            ->assertOk()
            ->assertJsonPath('data.0.id', $bundle->id);
    }

    public function test_operation_bundles_listing_excludes_archived(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $active = $this->makeBundle([]);
        $archived = $this->makeBundle([]);
        $archived->update(['is_archived' => true]);

        $this->getJson('/admin/operation/bundles')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);
    }

    public function test_operation_bundle_stats_counts_pending_and_completed(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->makeBundle([]);
        $completed = $this->makeBundle([]);
        $completed->update(['assemble_time' => 10, 'extra_fees' => 5]);
        $archived = $this->makeBundle([]);
        $archived->update(['is_archived' => true]);

        $this->getJson('/admin/operation/bundles/stats')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.pending', 1)
            ->assertJsonPath('data.completed', 1);
    }

    public function test_operation_bundle_lead_time_uses_chosen_supplier(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $chosen = $this->makeSupplier();
        $other = $this->makeSupplier();
        $product = $this->makeVariation();

        // The chosen supplier is slower (10 days); a cheaper non-chosen supplier
        // is faster (3 days) and must not be used for the bundle lead time.
        $this->attachQuote($product, $chosen, 1000000, 10, true);
        $this->attachQuote($product, $other, 900000, 3, false);

        $bundle = $this->makeBundle([['product_id' => $product->id, 'quantity' => 1]]);

        $this->getJson("/admin/operation/bundles/{$bundle->id}")
            ->assertOk()
            ->assertJsonPath('bundle.lead_time', 10);

        $this->getJson('/admin/operation/bundles')
            ->assertOk()
            ->assertJsonPath('data.0.lead_time_normal', 10)
            ->assertJsonPath('data.0.lead_time_vip', 8);
    }

    public function test_operation_bundle_listing_includes_bundle_category_and_filter(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $categoryA = BundleCategory::create(['name' => 'Cat A', 'slug' => 'cat-a']);
        $categoryB = BundleCategory::create(['name' => 'Cat B', 'slug' => 'cat-b']);

        $a = $this->makeBundle([]);
        $a->update(['bundle_category_id' => $categoryA->id]);

        $b = $this->makeBundle([]);
        $b->update(['bundle_category_id' => $categoryB->id]);

        $this->getJson("/admin/operation/bundles?bundle_category_id={$categoryA->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $a->id)
            ->assertJsonPath('data.0.bundle_category.id', $categoryA->id);
    }

    protected function attachQuote(Product $product, Supplier $supplier, float $rial, int $normalDays, bool $primary): void
    {
        $product->suppliers()->syncWithoutDetaching([
            $supplier->id => ['is_primary' => $primary, 'inquiries_enabled' => true],
        ]);

        $quote = SupplierQuote::create([
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'can_supply' => true,
            'offered_price' => $rial,
            'offered_price_dollar' => ExchangeRate::rialToDollar($rial),
            'submitted_at' => now(),
        ]);

        $quote->leadTimes()->create([
            'normal_days' => $normalDays,
            'vip_days' => max(1, $normalDays - 2),
        ]);
    }
}
