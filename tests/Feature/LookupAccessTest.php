<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LookupAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(array $permissions = []): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Lookup',
            'last_name' => Str::random(4),
            'email' => 'lookup'.Str::random(6).'@example.com',
            'password' => bcrypt('password'),
        ]);

        foreach ($permissions as $permission) {
            $admin->givePermissionTo(Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'admin-api',
            ]));
        }

        return $admin;
    }

    public function test_shared_lookups_are_available_to_any_authenticated_admin(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin-api');

        $this->getJson('/admin/input-sources')->assertOk();
        $this->getJson('/admin/lead-categories')->assertOk();
        $this->getJson('/admin/showroom-slots/availability?from=1405/07/25&days=1')->assertOk();
        $this->getJson('/admin/sales/products')->assertOk();
        $this->getJson('/admin/sales/bundles')->assertOk();
        $this->getJson('/admin/product-categories')->assertOk();
        $this->getJson('/admin/bundles/product-options')->assertOk();
    }

    public function test_prospector_can_read_marketing_lookups(): void
    {
        $admin = $this->makeAdmin(['marketing.leads.prospector']);

        $this->actingAs($admin, 'admin-api');

        $this->getJson('/admin/input-sources')->assertOk();
        $this->getJson('/admin/lead-categories')->assertOk();
        $this->getJson('/admin/showroom-slots/availability?from=1405/07/25&days=1')->assertOk();
        $this->getJson('/admin/sales/products')->assertOk();
        $this->getJson('/admin/sales/bundles')->assertOk();
        $this->getJson('/admin/product-categories')->assertOk();
        $this->getJson('/admin/bundles/product-options')->assertOk();
    }

    public function test_sales_negotiator_can_read_sales_lookups_and_bundles(): void
    {
        $admin = $this->makeAdmin(['sales.leads.negotiate']);

        $this->actingAs($admin, 'admin-api');

        $this->getJson('/admin/lead-categories')->assertOk();
        $this->getJson('/admin/showroom-slots/availability?from=1405/07/25&days=1')->assertOk();
        $this->getJson('/admin/sales/products')->assertOk();
        $this->getJson('/admin/sales/bundles')->assertOk();
        $this->getJson('/admin/product-categories')->assertOk();
        $this->getJson('/admin/bundles')->assertOk();
        $this->getJson('/admin/bundles/product-options')->assertOk();
    }

    public function test_sales_super_negotiator_can_read_sales_bundles(): void
    {
        $admin = $this->makeAdmin(['sales.leads.super-negotiator']);

        $this->actingAs($admin, 'admin-api');

        $this->getJson('/admin/sales/bundles')->assertOk();
        $this->getJson('/admin/bundles')->assertOk();
    }

    public function test_sales_price_inquiry_role_can_read_product_categories(): void
    {
        $admin = $this->makeAdmin(['sales.price-inquiries.view']);

        $this->actingAs($admin, 'admin-api');

        $this->getJson('/admin/product-categories')->assertOk();
        $this->getJson('/admin/bundles')->assertOk();
    }

    public function test_supply_officer_can_read_bundle_product_options(): void
    {
        $admin = $this->makeAdmin(['supply.officer']);

        $this->actingAs($admin, 'admin-api');

        $this->getJson('/admin/bundles/product-options')->assertOk();
    }

    public function test_approvals_view_can_read_pending_suppliers(): void
    {
        $admin = $this->makeAdmin(['approvals.view']);

        Supplier::create([
            'name' => 'Pending Supplier',
            'status' => 'pending_approval',
            'is_active' => true,
            'is_profile_completed' => false,
        ]);

        $this->actingAs($admin, 'admin-api');

        $this->getJson('/admin/suppliers?status=pending_approval')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_marketing_prospector_can_read_customer_assignments(): void
    {
        $admin = $this->makeAdmin(['marketing.leads.prospector']);
        $customer = Customer::create(['legal_name' => 'Test Customer']);

        $this->actingAs($admin, 'admin-api');

        $this->getJson("/admin/customers/{$customer->id}/assignments")->assertOk();
    }

    public function test_supply_officer_can_read_products_and_suppliers(): void
    {
        $admin = $this->makeAdmin(['supply.officer']);

        $this->actingAs($admin, 'admin-api');

        $this->getJson('/admin/products')->assertOk();
        $this->getJson('/admin/suppliers')->assertOk();
    }
}
