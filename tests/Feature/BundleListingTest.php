<?php

namespace Tests\Feature;

use App\Actions\Bundle\CreateBundleAction;
use App\Models\Admin;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BundleListingTest extends TestCase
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
            'email' => 'actor'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeVariationWithSupplier(int $normalDays, int $vipDays): Product
    {
        $parent = Product::create([
            'name' => 'Parent '.Str::random(4),
            'slug' => 'parent-'.Str::random(6),
        ]);

        $variation = Product::create([
            'name' => 'Red',
            'slug' => 'red-'.Str::random(6),
            'parent_id' => $parent->id,
        ]);

        $supplier = Supplier::create([
            'name' => 'Sup '.Str::random(4),
            'status' => 'approved',
            'is_active' => true,
            'is_profile_completed' => true,
        ]);

        $variation->suppliers()->syncWithoutDetaching([
            $supplier->id => [
                'is_primary' => true,
                'inquiries_enabled' => true,
                'last_quoted_price' => 1000000,
                'last_quoted_price_dollar' => 1.0,
            ],
        ]);

        $quote = SupplierQuote::create([
            'product_id' => $variation->id,
            'supplier_id' => $supplier->id,
            'can_supply' => true,
            'offered_price' => 1000000,
            'offered_price_dollar' => 1.0,
            'submitted_at' => now(),
        ]);

        $quote->leadTimes()->create([
            'max_quantity' => 1000,
            'normal_days' => $normalDays,
            'vip_days' => $vipDays,
        ]);

        Inquiry::create([
            'product_id' => $variation->id,
            'request_code' => Inquiry::generateRequestCode(),
            'status' => 'approved',
            'sale_price_rial' => 2000000,
            'sale_price_dollar' => 2.0,
        ]);

        return $variation;
    }

    public function test_bundle_create_and_update_store_sepidar_code(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $variation = $this->makeVariationWithSupplier(8, 2);

        $response = $this->postJson('/admin/bundles', [
            'name' => 'Sepidar Bundle',
            'bundle_type' => 'odm',
            'bundle_sepidar_code' => 'BND-9002',
            'bom' => [['product_id' => $variation->id, 'quantity' => 1]],
        ])->assertCreated()
            ->assertJsonPath('data.bundle_sepidar_code', 'BND-9002');

        $id = $response->json('data.id');

        $this->putJson("/admin/bundles/{$id}", [
            'bundle_sepidar_code' => 'BND-9003',
        ])->assertOk()
            ->assertJsonPath('data.bundle_sepidar_code', 'BND-9003');

        $this->postJson('/admin/bundles', [
            'name' => 'Duplicate Sepidar Bundle',
            'bundle_type' => 'odm',
            'bundle_sepidar_code' => 'BND-9003',
            'bom' => [['product_id' => $variation->id, 'quantity' => 1]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('bundle_sepidar_code');
    }

    public function test_bundle_resource_exposes_creator(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        $variation = $this->makeVariationWithSupplier(8, 2);
        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Creator Bundle',
            'bundle_type' => 'odm',
            'bom' => [['product_id' => $variation->id, 'quantity' => 1]],
        ]);

        $this->getJson("/admin/bundles/{$bundle->id}")
            ->assertOk()
            ->assertJsonPath('data.created_by', $admin->id)
            ->assertJsonPath('data.creator.id', $admin->id);
    }

    public function test_bundle_listing_exposes_sepidar_code_lead_times_and_calculated_price(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $a = $this->makeVariationWithSupplier(8, 2);
        $b = $this->makeVariationWithSupplier(5, 1);

        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Lead Time Bundle',
            'slug' => 'lead-time-bundle',
            'bundle_sepidar_code' => 'BND-9001',
            'bundle_type' => 'odm',
            'bom' => [
                ['product_id' => $a->id, 'quantity' => 1],
                ['product_id' => $b->id, 'quantity' => 1],
            ],
        ]);

        $this->getJson('/admin/bundles')
            ->assertOk()
            ->assertJsonPath('data.0.id', $bundle->id)
            ->assertJsonPath('data.0.bundle_sepidar_code', 'BND-9001')
            ->assertJsonPath('data.0.lead_time_normal', 8)
            ->assertJsonPath('data.0.lead_time_vip', 2)
            ->assertJsonPath('data.0.price', '2000000.00');
    }
}
