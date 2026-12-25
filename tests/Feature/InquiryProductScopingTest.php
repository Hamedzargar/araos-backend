<?php

namespace Tests\Feature;

use App\Actions\Bundle\CreateBundleAction;
use App\Models\Admin;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\UnitOfMeasure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InquiryProductScopingTest extends TestCase
{
    use RefreshDatabase;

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

    protected function makeSupplier(string $name = 'Supplier'): Supplier
    {
        return Supplier::create(['name' => $name, 'status' => 'approved', 'is_active' => true, 'is_profile_completed' => true]);
    }

    protected function makeVariation(): Product
    {
        $parent = Product::create([
            'name' => 'Parent',
            'slug' => 'parent-'.Str::random(4),
        ]);

        return Product::create([
            'name' => 'Red',
            'slug' => 'parent-red-'.Str::random(4),
            'parent_id' => $parent->id,
        ]);
    }

    protected function makeVariationOf(Product $parent, string $name): Product
    {
        return Product::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::random(4),
            'parent_id' => $parent->id,
        ]);
    }

    protected function attachSupplier(Product $product, Supplier $supplier, bool $primary = true): void
    {
        $product->suppliers()->attach($supplier->id, [
            'is_primary' => $primary,
            'inquiries_enabled' => true,
        ]);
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

    protected function pricingPayload(UnitOfMeasure $uom, float $price = 100000): array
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

    public function test_bundle_inquiries_are_reused_across_bundles_for_same_variation(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $variation = $this->makeVariation();
        $supplier = $this->makeSupplier();
        $this->attachSupplier($variation, $supplier);

        foreach (['Bundle A', 'Bundle B'] as $name) {
            $this->postJson('/admin/bundles', [
                'name' => $name,
                'bundle_type' => 'odm',
                'bom' => [['product_id' => $variation->id, 'quantity' => 1, 'check_mode' => 'mandatory']],
            ])->assertCreated();
        }

        $this->assertSame(1, Inquiry::where('product_id', $variation->id)->count());
    }

    public function test_bundle_generation_covers_tree_alternatives_and_brandings(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $bomParent = Product::create(['name' => 'BOM Parent', 'slug' => 'bom-parent-'.Str::random(4), 'is_brandable' => false]);
        $brandingParent = Product::create(['name' => 'Branding Parent', 'slug' => 'branding-parent-'.Str::random(4), 'is_brandable' => true]);

        $v1 = $this->makeVariationOf($bomParent, 'V1');
        $v2 = $this->makeVariationOf($bomParent, 'V2');
        $v3 = $this->makeVariationOf($bomParent, 'V3');
        $v4 = $this->makeVariationOf($brandingParent, 'V4');

        $this->postJson('/admin/bundles', [
            'name' => 'Bundle',
            'bundle_type' => 'oem',
            'bom' => [[
                'product_id' => $v1->id,
                'quantity' => 1,
                'check_mode' => 'mandatory',
                'change_type' => 'alternative',
                'alternatives' => [['product_id' => $v3->id, 'quantity' => 1]],
                'children' => [['product_id' => $v2->id, 'quantity' => 1]],
            ]],
            'brandings' => [['product_id' => $v4->id]],
        ])->assertCreated();

        $this->assertSame(4, Inquiry::whereIn('product_id', [$v1->id, $v2->id, $v3->id, $v4->id])->count());
    }

    public function test_bundle_filter_matches_inquiries_for_products_in_bundle(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $inBundle = $this->makeVariation();
        $outside = $this->makeVariation();

        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Bundle A',
            'bundle_type' => 'odm',
            'bom' => [['product_id' => $inBundle->id, 'quantity' => 1]],
        ]);

        $inQuery = Inquiry::where('product_id', $inBundle->id)->firstOrFail();
        $this->makeInquiry($outside);

        $this->getJson("/admin/inquiries?bundle_id={$bundle->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inQuery->id);
    }

    public function test_assigning_supplier_connects_it_to_product(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeVariation();
        $supplier = $this->makeSupplier();
        $inquiry = $this->makeInquiry($product);

        $this->postJson("/admin/inquiries/{$inquiry->id}/suppliers", [
            'supplier_ids' => [$supplier->id],
        ])->assertOk();

        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'inquiries_enabled' => true,
        ]);
    }

    public function test_saving_pricing_persists_quote_on_product_without_preexisting_link(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeVariation();
        $supplier = $this->makeSupplier();
        $uom = UnitOfMeasure::create(['name' => 'Count', 'symbol' => 'تعداد']);
        $inquiry = $this->makeInquiry($product);

        $this->assertDatabaseMissing('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
        ]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 150000))
            ->assertOk();

        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'last_quoted_price' => 150000,
        ]);
    }

    public function test_approving_supplier_marks_it_primary_on_product(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeVariation();
        $supplier = $this->makeSupplier();
        $uom = UnitOfMeasure::create(['name' => 'Count', 'symbol' => 'تعداد']);
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", [
            'supplier_id' => $supplier->id,
        ])->assertOk();

        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'is_primary' => true,
        ]);
    }

    public function test_main_supplier_opt_out_regresses_inquiry(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeVariation();
        $supplierA = $this->makeSupplier('Supplier A');
        $supplierB = $this->makeSupplier('Supplier B');
        $uom = UnitOfMeasure::create(['name' => 'Count', 'symbol' => 'تعداد']);
        $inquiry = $this->makeInquiry($product, [$supplierA->id, $supplierB->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplierA), $this->pricingPayload($uom))->assertOk();
        $this->putJson($this->pricingUrl($inquiry, $supplierB), $this->pricingPayload($uom, 120000))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplierA->id])->assertOk();

        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'approved']);

        // Main supplier opts out -> approval cleared, step 3 reopened (pending).
        $this->postJson("/admin/products/{$product->id}/supplier-inquiry-preference", [
            'supplier_id' => $supplierA->id,
            'inquiries_enabled' => false,
        ])->assertOk();

        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'pending']);
        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplierA->id,
            'is_primary' => false,
        ]);
    }

    public function test_non_main_supplier_opt_out_keeps_inquiry_approved(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeVariation();
        $supplierA = $this->makeSupplier('Supplier A');
        $supplierB = $this->makeSupplier('Supplier B');
        $uom = UnitOfMeasure::create(['name' => 'Count', 'symbol' => 'تعداد']);
        $inquiry = $this->makeInquiry($product, [$supplierA->id, $supplierB->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplierA), $this->pricingPayload($uom))->assertOk();
        $this->putJson($this->pricingUrl($inquiry, $supplierB), $this->pricingPayload($uom, 120000))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplierA->id])->assertOk();

        // A non-main supplier opting out leaves the approval and chosen supplier intact.
        $this->postJson("/admin/products/{$product->id}/supplier-inquiry-preference", [
            'supplier_id' => $supplierB->id,
            'inquiries_enabled' => false,
        ])->assertOk();

        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'approved']);
        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplierA->id,
            'is_primary' => true,
        ]);
    }
}
