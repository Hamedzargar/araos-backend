<?php

namespace Tests\Feature;

use App\Actions\Bundle\CreateBundleAction;
use App\Models\Admin;
use App\Models\Inquiry;
use App\Models\InquirySupplier;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\UnitOfMeasure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InquiryProductScopingTest extends TestCase
{
    use DatabaseMigrations;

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
        return Supplier::create(['name' => $name, 'status' => 'approved', 'is_active' => true]);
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

    protected function attachSupplier(Product $product, Supplier $supplier): void
    {
        $product->suppliers()->attach($supplier->id, [
            'is_primary' => true,
            'inquiries_enabled' => true,
        ]);
    }

    protected function makeInquiry(Product $product, array $supplierIds = []): Inquiry
    {
        $inquiry = Inquiry::create([
            'product_id' => $product->id,
            'is_manual' => true,
            'request_code' => Inquiry::generateRequestCode(),
            'status' => 'supplier_assignment',
            'expires_at' => now()->addHours(24),
        ]);

        foreach ($supplierIds as $supplierId) {
            InquirySupplier::create([
                'inquiry_id' => $inquiry->id,
                'supplier_id' => $supplierId,
                'status' => 'assigned',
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
                'bom' => [['product_id' => $variation->id, 'quantity' => 1]],
            ])->assertCreated();
        }

        $this->assertSame(1, Inquiry::where('product_id', $variation->id)->count());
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

        $inQuery = $this->makeInquiry($inBundle);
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
        $inquiry = $this->makeInquiry($product, [$supplier->id]);
        $inquirySupplier = $inquiry->inquirySuppliers()->first();

        $this->assertDatabaseMissing('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
        ]);

        $this->putJson("/admin/inquiry-suppliers/{$inquirySupplier->id}/pricing", $this->pricingPayload($uom, 150000))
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
        $inquirySupplier = $inquiry->inquirySuppliers()->first();

        $this->putJson("/admin/inquiry-suppliers/{$inquirySupplier->id}/pricing", $this->pricingPayload($uom))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", [
            'inquiry_supplier_id' => $inquirySupplier->id,
        ])->assertOk();

        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'is_primary' => true,
        ]);
    }
}
