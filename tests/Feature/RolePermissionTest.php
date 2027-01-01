<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Bundle;
use App\Models\DataEntryRequest;
use App\Models\Department;
use App\Models\Lead;
use App\Models\LeadItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\SalesMeeting;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function makeSuperAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'super'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makePermission(string $name): Permission
    {
        return Permission::firstOrCreate([
            'name' => $name,
            'guard_name' => 'admin-api',
        ]);
    }

    public function test_permission_catalog_returns_groups_and_own_variants(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->makePermission('suppliers.view');
        $this->makePermission('suppliers.view.own');

        $this->getJson('/admin/permissions')
            ->assertOk()
            ->assertJsonStructure([
                'groups' => [
                    ['key', 'label', 'permissions' => [['name', 'label']]],
                ],
                'permissions' => [
                    ['id', 'name', 'label'],
                ],
            ])
            ->assertJsonPath('groups.0.key', 'departments');
    }

    public function test_modules_route_returns_dynamic_modules(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->getJson('/admin/modules')
            ->assertOk()
            ->assertJsonStructure([
                'modules' => [
                    ['key', 'label', 'permissions' => [['name', 'label', 'scope']]],
                ],
            ])
            ->assertJsonPath('modules.0.key', 'departments');
    }

    public function test_can_create_a_role_with_modules_and_permissions(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->makePermission('suppliers.view');
        $this->makePermission('suppliers.edit');

        $this->postJson('/admin/roles', [
            'name' => 'supplier-manager',
            'label' => 'مدیر تامین',
            'description' => 'مدیریت تامین‌کنندگان',
            'modules' => ['suppliers'],
            'permissions' => ['suppliers.view', 'suppliers.edit'],
        ])->assertCreated()
            ->assertJsonPath('role.name', 'supplier-manager')
            ->assertJsonPath('role.label', 'مدیر تامین')
            ->assertJsonPath('role.modules', ['suppliers'])
            ->assertJsonCount(2, 'role.permissions');
    }

    public function test_can_update_role_modules_and_permissions(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->makePermission('suppliers.view');
        $this->makePermission('suppliers.edit');

        $role = Role::create([
            'name' => 'supplier-manager',
            'label' => 'مدیر تامین',
            'guard_name' => 'admin-api',
            'team_id' => null,
            'modules' => ['suppliers'],
        ]);
        $role->syncPermissions(['suppliers.view', 'suppliers.edit']);

        $this->putJson("/admin/roles/{$role->id}", [
            'label' => 'مدیر تامین ارشد',
            'modules' => ['suppliers', 'inquiries'],
            'permissions' => ['suppliers.view'],
        ])->assertOk()
            ->assertJsonPath('role.label', 'مدیر تامین ارشد')
            ->assertJsonPath('role.modules', ['suppliers', 'inquiries'])
            ->assertJsonCount(1, 'role.permissions');
    }

    public function test_cannot_delete_a_role_assigned_to_admins(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $role = Role::create([
            'name' => 'supplier-manager',
            'label' => 'مدیر تامین',
            'guard_name' => 'admin-api',
            'team_id' => null,
            'modules' => ['suppliers'],
        ]);

        $admin = Admin::create([
            'first_name' => 'Supplier',
            'last_name' => 'Admin',
            'email' => 'supplier'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $admin->assignRole($role);

        $this->deleteJson("/admin/roles/{$role->id}")->assertStatus(409);
    }

    public function test_auth_me_exposes_modules_permissions_and_departments(): void
    {
        $this->makePermission('suppliers.view');
        $this->makePermission('suppliers.edit');

        $department = Department::create([
            'name' => 'تامین',
            'slug' => 'supply',
            'is_active' => true,
        ]);

        $admin = Admin::create([
            'first_name' => 'Supplier',
            'last_name' => 'Admin',
            'email' => 'supplier'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $role = Role::create([
            'name' => 'supplier-manager',
            'label' => 'مدیر تامین',
            'guard_name' => 'admin-api',
            'team_id' => null,
            'modules' => ['suppliers'],
        ]);
        $role->syncPermissions(['suppliers.view', 'suppliers.edit']);

        $admin->assignRole($role);
        $admin->departments()->sync([$department->id]);

        $this->actingAs($admin, 'admin-api');

        $this->getJson('/admin/auth/me')
            ->assertOk()
            ->assertJsonPath('admin.is_super_admin', false)
            ->assertJsonPath('admin.modules', ['suppliers'])
            ->assertJsonCount(2, 'admin.permissions')
            ->assertJsonFragment(['suppliers.edit'])
            ->assertJsonPath('admin.departments.0.key', 'supply');

        $this->getJson('/admin/auth/permissions')
            ->assertOk()
            ->assertJsonPath('is_super_admin', false)
            ->assertJsonPath('modules', ['suppliers'])
            ->assertJsonCount(2, 'permissions')
            ->assertJsonPath('departments.0.key', 'supply');
    }

    public function test_own_scope_can_update_own_record_only(): void
    {
        $this->makePermission('suppliers.view.own');
        $this->makePermission('suppliers.edit.own');

        $admin = Admin::create([
            'first_name' => 'Own',
            'last_name' => 'Admin',
            'email' => 'own'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $other = Admin::create([
            'first_name' => 'Other',
            'last_name' => 'Admin',
            'email' => 'other'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $role = Role::create([
            'name' => 'supplier-own',
            'label' => 'کارشناس تامین',
            'guard_name' => 'admin-api',
            'team_id' => null,
            'modules' => ['suppliers'],
        ]);
        $role->syncPermissions(['suppliers.view.own', 'suppliers.edit.own']);

        $admin->assignRole($role);

        $own = Supplier::create([
            'name' => 'Own Supplier',
            'status' => 'approved',
            'is_active' => true,
            'is_profile_completed' => true,
            'created_by' => $admin->id,
        ]);

        $otherSupplier = Supplier::create([
            'name' => 'Other Supplier',
            'status' => 'approved',
            'is_active' => true,
            'is_profile_completed' => true,
            'created_by' => $other->id,
        ]);

        $this->actingAs($admin, 'admin-api');

        $this->putJson("/admin/suppliers/{$own->id}", ['name' => 'Own Updated'])->assertOk();
        $this->putJson("/admin/suppliers/{$otherSupplier->id}", ['name' => 'Other Updated'])->assertForbidden();
    }

    public function test_product_and_bundle_settings_permissions_are_separate(): void
    {
        $productViewer = Admin::create([
            'first_name' => 'Product',
            'last_name' => 'Viewer',
            'email' => 'product-viewer'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $productViewer->givePermissionTo($this->makePermission('products.settings.view'));

        $this->actingAs($productViewer, 'admin-api');
        $this->getJson('/admin/product-categories')->assertOk();
        $this->getJson('/admin/product-brands')->assertOk();
        $this->getJson('/admin/bundle-categories')->assertForbidden();
        $this->getJson('/admin/bundle-tags')->assertForbidden();
        $this->postJson('/admin/product-categories', ['name' => 'Blocked'])->assertForbidden();

        $bundleManager = Admin::create([
            'first_name' => 'Bundle',
            'last_name' => 'Manager',
            'email' => 'bundle-manager'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $bundleManager->givePermissionTo([
            $this->makePermission('bundles.settings.view'),
            $this->makePermission('bundles.settings.manage'),
        ]);

        $this->actingAs($bundleManager, 'admin-api');
        $this->getJson('/admin/bundle-categories')->assertOk();
        $this->postJson('/admin/bundle-categories', ['name' => 'Bundle Cat'])->assertCreated();
        $this->getJson('/admin/product-categories')->assertOk();

        $legacyViewer = Admin::create([
            'first_name' => 'Legacy',
            'last_name' => 'Viewer',
            'email' => 'legacy-viewer'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $legacyViewer->givePermissionTo($this->makePermission('categories.view'));

        $this->actingAs($legacyViewer, 'admin-api');
        $this->getJson('/admin/product-categories')->assertOk();
        $this->getJson('/admin/bundle-categories')->assertForbidden();
    }

    public function test_product_manage_own_and_view_permissions(): void
    {
        $other = Admin::create([
            'first_name' => 'Product',
            'last_name' => 'Other',
            'email' => 'product-other'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $ownManager = Admin::create([
            'first_name' => 'Own',
            'last_name' => 'Manager',
            'email' => 'own-manager'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $ownManager->givePermissionTo($this->makePermission('products.manage.own'));

        $ownProduct = Product::create([
            'name' => 'Own Product',
            'slug' => 'own-product-'.Str::random(4),
            'created_by' => $ownManager->id,
        ]);
        $otherProduct = Product::create([
            'name' => 'Other Product',
            'slug' => 'other-product-'.Str::random(4),
            'created_by' => $other->id,
        ]);

        $this->actingAs($ownManager, 'admin-api');
        $this->getJson('/admin/products')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownProduct->id);
        $this->postJson('/admin/products', [])->assertStatus(422);
        $this->putJson("/admin/products/{$ownProduct->id}", ['name' => 'Own Updated'])->assertOk();
        $this->putJson("/admin/products/{$otherProduct->id}", ['name' => 'Blocked'])->assertForbidden();
        $this->deleteJson("/admin/products/{$otherProduct->id}")->assertForbidden();

        $viewer = Admin::create([
            'first_name' => 'Product',
            'last_name' => 'Viewer',
            'email' => 'product-viewer'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $viewer->givePermissionTo($this->makePermission('products.view'));

        $this->actingAs($viewer, 'admin-api');
        $this->getJson('/admin/products')->assertOk()->assertJsonCount(2, 'data');
        $this->putJson("/admin/products/{$ownProduct->id}", ['name' => 'Blocked'])->assertForbidden();
        $this->postJson('/admin/products', [])->assertForbidden();

        $viewer->givePermissionTo($this->makePermission('products.manage.own'));
        $this->actingAs($viewer, 'admin-api');
        $this->getJson('/admin/products')->assertOk()->assertJsonCount(2, 'data');
        $this->putJson("/admin/products/{$otherProduct->id}", ['name' => 'Blocked'])->assertForbidden();

        $manager = Admin::create([
            'first_name' => 'Product',
            'last_name' => 'Manager',
            'email' => 'product-manager'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $manager->givePermissionTo($this->makePermission('products.manage'));

        $this->actingAs($manager, 'admin-api');
        $this->getJson('/admin/products')->assertOk()->assertJsonCount(2, 'data');
        $this->putJson("/admin/products/{$otherProduct->id}", ['name' => 'Managed'])->assertOk();
        $this->postJson('/admin/products', [])->assertStatus(422);

        $legacy = Admin::create([
            'first_name' => 'Legacy',
            'last_name' => 'Product',
            'email' => 'legacy-product'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $legacy->givePermissionTo($this->makePermission('products.create'));

        $this->actingAs($legacy, 'admin-api');
        $this->getJson('/admin/products')->assertForbidden();
        $this->postJson('/admin/products', [])->assertForbidden();
    }

    public function test_supplier_inquiry_preference_is_supply_manager_only(): void
    {
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $supplier = Supplier::create([
            'name' => 'Supplier',
            'status' => 'approved',
            'is_active' => true,
            'is_profile_completed' => true,
        ]);

        $generalProduct = Product::create([
            'name' => 'General Product',
            'slug' => 'general-product-'.Str::random(4),
            'product_type' => 'general',
        ]);
        $generalProduct->suppliers()->attach($supplier->id, [
            'is_primary' => true,
            'inquiries_enabled' => true,
        ]);

        $printedProduct = Product::create([
            'name' => 'Printed Product',
            'slug' => 'printed-product-'.Str::random(4),
            'product_type' => 'printed',
        ]);
        $printedProduct->suppliers()->attach($supplier->id, [
            'is_primary' => true,
            'inquiries_enabled' => true,
        ]);

        $productManager = Admin::create([
            'first_name' => 'Product',
            'last_name' => 'Manager',
            'email' => 'product-manager-pref'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $productManager->givePermissionTo($this->makePermission('products.manage'));

        $this->actingAs($productManager, 'admin-api');
        $this->postJson("/admin/products/{$generalProduct->id}/supplier-inquiry-preference", [
            'supplier_id' => $supplier->id,
            'inquiries_enabled' => false,
        ])->assertForbidden();

        $supplyManager = Admin::create([
            'first_name' => 'Supply',
            'last_name' => 'Manager',
            'email' => 'supply-manager-pref'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $supplyManager->givePermissionTo($this->makePermission('supply.manager'));

        $this->actingAs($supplyManager, 'admin-api');
        $this->postJson("/admin/products/{$generalProduct->id}/supplier-inquiry-preference", [
            'supplier_id' => $supplier->id,
            'inquiries_enabled' => false,
        ])->assertOk();

        $printedManager = Admin::create([
            'first_name' => 'Printed',
            'last_name' => 'Manager',
            'email' => 'printed-manager-pref'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $printedManager->givePermissionTo($this->makePermission('supply.printed-manager'));

        $this->actingAs($printedManager, 'admin-api');
        $this->postJson("/admin/products/{$generalProduct->id}/supplier-inquiry-preference", [
            'supplier_id' => $supplier->id,
            'inquiries_enabled' => true,
        ])->assertForbidden();
        $this->postJson("/admin/products/{$printedProduct->id}/supplier-inquiry-preference", [
            'supplier_id' => $supplier->id,
            'inquiries_enabled' => false,
        ])->assertOk();

        $officer = Admin::create([
            'first_name' => 'Supply',
            'last_name' => 'Officer',
            'email' => 'supply-officer-pref'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $officer->givePermissionTo($this->makePermission('supply.officer'));

        $this->actingAs($officer, 'admin-api');
        $this->postJson("/admin/products/{$generalProduct->id}/supplier-inquiry-preference", [
            'supplier_id' => $supplier->id,
            'inquiries_enabled' => true,
        ])->assertForbidden();
    }

    public function test_bundle_manage_own_and_view_permissions(): void
    {
        $other = Admin::create([
            'first_name' => 'Bundle',
            'last_name' => 'Other',
            'email' => 'bundle-other'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $ownManager = Admin::create([
            'first_name' => 'Own',
            'last_name' => 'Bundle Manager',
            'email' => 'own-bundle-manager'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $ownManager->givePermissionTo($this->makePermission('bundles.manage.own'));

        $ownBundle = Bundle::create([
            'name' => 'Own Bundle',
            'slug' => 'own-bundle-'.Str::random(4),
            'created_by' => $ownManager->id,
        ]);
        $otherBundle = Bundle::create([
            'name' => 'Other Bundle',
            'slug' => 'other-bundle-'.Str::random(4),
            'created_by' => $other->id,
        ]);

        $this->actingAs($ownManager, 'admin-api');
        $this->getJson('/admin/bundles')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownBundle->id);
        $this->postJson('/admin/bundles', [])->assertStatus(422);
        $this->putJson("/admin/bundles/{$ownBundle->id}", ['name' => 'Own Updated'])->assertOk();
        $this->putJson("/admin/bundles/{$otherBundle->id}", ['name' => 'Blocked'])->assertForbidden();
        $this->deleteJson("/admin/bundles/{$otherBundle->id}")->assertForbidden();

        $viewer = Admin::create([
            'first_name' => 'Bundle',
            'last_name' => 'Viewer',
            'email' => 'bundle-viewer'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $viewer->givePermissionTo($this->makePermission('bundles.view'));

        $this->actingAs($viewer, 'admin-api');
        $this->getJson('/admin/bundles')->assertOk()->assertJsonCount(2, 'data');
        $this->putJson("/admin/bundles/{$ownBundle->id}", ['name' => 'Blocked'])->assertForbidden();
        $this->postJson('/admin/bundles', [])->assertForbidden();

        $viewer->givePermissionTo($this->makePermission('bundles.manage.own'));
        $this->actingAs($viewer, 'admin-api');
        $this->getJson('/admin/bundles')->assertOk()->assertJsonCount(2, 'data');
        $this->putJson("/admin/bundles/{$otherBundle->id}", ['name' => 'Blocked'])->assertForbidden();

        $manager = Admin::create([
            'first_name' => 'Bundle',
            'last_name' => 'Manager',
            'email' => 'bundle-manager'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $manager->givePermissionTo($this->makePermission('bundles.manage'));

        $this->actingAs($manager, 'admin-api');
        $this->getJson('/admin/bundles')->assertOk()->assertJsonCount(2, 'data');
        $this->putJson("/admin/bundles/{$otherBundle->id}", ['name' => 'Managed'])->assertOk();
        $this->postJson('/admin/bundles', [])->assertStatus(422);

        $legacy = Admin::create([
            'first_name' => 'Legacy',
            'last_name' => 'Bundle',
            'email' => 'legacy-bundle'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $legacy->givePermissionTo($this->makePermission('bundles.create'));

        $this->actingAs($legacy, 'admin-api');
        $this->getJson('/admin/bundles')->assertForbidden();
        $this->postJson('/admin/bundles', [])->assertForbidden();

        $pricingOnly = Admin::create([
            'first_name' => 'Pricing',
            'last_name' => 'Only',
            'email' => 'pricing-only'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $pricingOnly->givePermissionTo($this->makePermission('bundles.pricing.manage'));

        $this->actingAs($pricingOnly, 'admin-api');
        $this->getJson('/admin/bundles')->assertForbidden();
    }

    public function test_supply_settings_permissions_for_work_areas_and_categories(): void
    {
        $viewer = Admin::create([
            'first_name' => 'Supply',
            'last_name' => 'Settings Viewer',
            'email' => 'supply-settings-viewer'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $viewer->givePermissionTo($this->makePermission('supply.settings.view'));

        $this->actingAs($viewer, 'admin-api');
        $this->getJson('/admin/suppliers/work-areas')->assertOk();
        $this->getJson('/admin/suppliers/categories')->assertOk();
        $this->postJson('/admin/suppliers/work-areas', ['name' => 'Blocked'])->assertForbidden();
        $this->postJson('/admin/suppliers/categories', ['name' => 'Blocked'])->assertForbidden();

        $manager = Admin::create([
            'first_name' => 'Supply',
            'last_name' => 'Settings Manager',
            'email' => 'supply-settings-manager'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $manager->givePermissionTo([
            $this->makePermission('supply.settings.view'),
            $this->makePermission('supply.settings.manage'),
        ]);

        $this->actingAs($manager, 'admin-api');
        $this->getJson('/admin/suppliers/work-areas')->assertOk();
        $areaId = $this->postJson('/admin/suppliers/work-areas', ['name' => 'Area'])->assertCreated()->json('data.id');
        $this->putJson("/admin/suppliers/work-areas/{$areaId}", ['name' => 'Area Updated'])->assertOk();
        $this->deleteJson("/admin/suppliers/work-areas/{$areaId}")->assertNoContent();

        $categoryId = $this->postJson('/admin/suppliers/categories', ['name' => 'Category'])->assertCreated()->json('data.id');
        $this->putJson("/admin/suppliers/categories/{$categoryId}", ['name' => 'Category Updated'])->assertOk();
        $this->deleteJson("/admin/suppliers/categories/{$categoryId}")->assertNoContent();

        $supplyManager = Admin::create([
            'first_name' => 'Supply',
            'last_name' => 'Manager',
            'email' => 'supply-manager-settings'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $supplyManager->givePermissionTo($this->makePermission('supply.manager'));

        $this->actingAs($supplyManager, 'admin-api');
        $this->getJson('/admin/suppliers/work-areas')->assertOk();
        $this->getJson('/admin/suppliers/categories')->assertOk();
        $this->postJson('/admin/suppliers/work-areas', ['name' => 'Blocked'])->assertForbidden();
        $this->postJson('/admin/suppliers/categories', ['name' => 'Blocked'])->assertForbidden();

        $legacy = Admin::create([
            'first_name' => 'Legacy',
            'last_name' => 'Supplier',
            'email' => 'legacy-supplier-settings'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $legacy->givePermissionTo([
            $this->makePermission('suppliers.view'),
            $this->makePermission('suppliers.edit'),
        ]);

        $this->actingAs($legacy, 'admin-api');
        $this->getJson('/admin/suppliers/work-areas')->assertOk();
        $this->getJson('/admin/suppliers/categories')->assertOk();
        $this->postJson('/admin/suppliers/work-areas', ['name' => 'Blocked'])->assertForbidden();
        $this->postJson('/admin/suppliers/categories', ['name' => 'Blocked'])->assertForbidden();
    }

    public function test_data_entry_request_permissions(): void
    {
        $lead = Lead::create(['stage' => 'lead']);
        $leadItem = LeadItem::create([
            'lead_id' => $lead->id,
            'type' => 'custom_product',
            'custom_name' => 'Custom Product',
            'quantity' => 10,
            'status' => 'draft',
        ]);

        $request = DataEntryRequest::create([
            'lead_id' => $lead->id,
            'lead_item_id' => $leadItem->id,
            'name' => 'Custom Product',
            'quantity' => 10,
            'status' => 'pending',
        ]);

        $viewer = Admin::create([
            'first_name' => 'Data',
            'last_name' => 'Viewer',
            'email' => 'data-viewer'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $viewer->givePermissionTo($this->makePermission('data-entry-requests.view'));

        $this->actingAs($viewer, 'admin-api');
        $this->getJson('/admin/data-entry-requests')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/admin/data-entry-requests/{$request->id}")->assertOk();
        $this->postJson("/admin/data-entry-requests/{$request->id}/cancel")->assertForbidden();
        $this->postJson("/admin/data-entry-requests/{$request->id}/assign", [
            'product_id' => 1,
        ])->assertForbidden();

        $manager = Admin::create([
            'first_name' => 'Data',
            'last_name' => 'Manager',
            'email' => 'data-manager'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $manager->givePermissionTo([
            $this->makePermission('data-entry-requests.view'),
            $this->makePermission('data-entry-requests.manage'),
        ]);

        $product = Product::create([
            'name' => 'Data Product',
            'slug' => 'data-product-'.Str::random(4),
        ]);

        $this->actingAs($manager, 'admin-api');
        $this->getJson('/admin/data-entry-requests')->assertOk();
        $this->postJson("/admin/data-entry-requests/{$request->id}/cancel")->assertOk();
        $this->postJson("/admin/data-entry-requests/{$request->id}/assign", [
            'product_id' => $product->id,
        ])->assertOk();

        $legacy = Admin::create([
            'first_name' => 'Legacy',
            'last_name' => 'Product',
            'email' => 'legacy-data'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $legacy->givePermissionTo([
            $this->makePermission('products.view'),
            $this->makePermission('products.manage'),
        ]);

        $this->actingAs($legacy, 'admin-api');
        $this->getJson('/admin/data-entry-requests')->assertForbidden();
        $this->postJson("/admin/data-entry-requests/{$request->id}/cancel")->assertForbidden();
    }

    public function test_operation_decisions_and_operation_bundles_permissions(): void
    {
        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $order = SupplyOrder::create([
            'warehouse_id' => $warehouse->id,
            'status' => 'ordered',
            'ordered_at' => now(),
        ]);
        $bundle = Bundle::create([
            'name' => 'Operation Bundle',
            'slug' => 'operation-bundle-'.Str::random(4),
        ]);

        $decisionViewer = Admin::create([
            'first_name' => 'Decision',
            'last_name' => 'Viewer',
            'email' => 'decision-viewer'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $decisionViewer->givePermissionTo($this->makePermission('operation-decisions.view'));

        $this->actingAs($decisionViewer, 'admin-api');
        $this->getJson('/admin/operation-decisions')->assertOk();
        $this->postJson("/admin/supply-orders/{$order->id}/operation-decision", [])->assertForbidden();

        $decisionManager = Admin::create([
            'first_name' => 'Decision',
            'last_name' => 'Manager',
            'email' => 'decision-manager'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $decisionManager->givePermissionTo([
            $this->makePermission('operation-decisions.view'),
            $this->makePermission('operation-decisions.manage'),
        ]);

        $this->actingAs($decisionManager, 'admin-api');
        $this->getJson('/admin/operation-decisions')->assertOk();
        $this->postJson("/admin/supply-orders/{$order->id}/operation-decision", [])->assertStatus(422);

        $bundleViewer = Admin::create([
            'first_name' => 'Operation',
            'last_name' => 'Bundle Viewer',
            'email' => 'operation-bundle-viewer'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $bundleViewer->givePermissionTo($this->makePermission('operation-bundles.view'));

        $this->actingAs($bundleViewer, 'admin-api');
        $this->getJson('/admin/operation/bundles')->assertOk();
        $this->getJson("/admin/operation/bundles/{$bundle->id}")->assertOk();
        $this->putJson("/admin/operation/bundles/{$bundle->id}", ['assemble_time' => 30])->assertForbidden();

        $bundleManager = Admin::create([
            'first_name' => 'Operation',
            'last_name' => 'Bundle Manager',
            'email' => 'operation-bundle-manager'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $bundleManager->givePermissionTo([
            $this->makePermission('operation-bundles.view'),
            $this->makePermission('operation-bundles.manage'),
        ]);

        $this->actingAs($bundleManager, 'admin-api');
        $this->getJson('/admin/operation/bundles')->assertOk();
        $this->putJson("/admin/operation/bundles/{$bundle->id}", ['assemble_time' => 30])->assertOk();

        $legacy = Admin::create([
            'first_name' => 'Legacy',
            'last_name' => 'Operations',
            'email' => 'legacy-operations'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $legacy->givePermissionTo([
            $this->makePermission('operations.view'),
            $this->makePermission('operations.edit'),
        ]);

        $this->actingAs($legacy, 'admin-api');
        $this->getJson('/admin/operation-decisions')->assertForbidden();
        $this->getJson('/admin/operation/bundles')->assertForbidden();
    }

    public function test_warehouse_permissions_and_stock_adjust(): void
    {
        $main = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $other = Warehouse::create(['name' => 'Other']);

        $ownManager = Admin::create([
            'first_name' => 'Warehouse',
            'last_name' => 'Own Manager',
            'email' => 'warehouse-own'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $ownManager->givePermissionTo($this->makePermission('warehouses.manage.own'));
        $main->users()->attach($ownManager->id);

        $this->actingAs($ownManager, 'admin-api');
        $this->getJson('/admin/warehouses')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $main->id);
        $this->putJson("/admin/warehouses/{$main->id}", ['name' => 'Main Updated'])->assertOk();
        $this->putJson("/admin/warehouses/{$other->id}", ['name' => 'Blocked'])->assertForbidden();
        $this->postJson('/admin/warehouses', ['name' => 'Created By Own'])->assertOk();

        $viewer = Admin::create([
            'first_name' => 'Warehouse',
            'last_name' => 'Viewer',
            'email' => 'warehouse-viewer'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $viewer->givePermissionTo($this->makePermission('warehouses.view'));

        $this->actingAs($viewer, 'admin-api');
        $this->getJson('/admin/warehouses')->assertOk()->assertJsonCount(3, 'data');
        $this->putJson("/admin/warehouses/{$main->id}", ['name' => 'Blocked'])->assertForbidden();

        $viewer->givePermissionTo($this->makePermission('warehouses.manage.own'));
        $this->actingAs($viewer, 'admin-api');
        $this->getJson('/admin/warehouses')->assertOk()->assertJsonCount(3, 'data');
        $this->putJson("/admin/warehouses/{$other->id}", ['name' => 'Blocked'])->assertForbidden();

        $manager = Admin::create([
            'first_name' => 'Warehouse',
            'last_name' => 'Manager',
            'email' => 'warehouse-manager'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $manager->givePermissionTo($this->makePermission('warehouses.manage'));

        $this->actingAs($manager, 'admin-api');
        $this->getJson('/admin/warehouses')->assertOk()->assertJsonCount(3, 'data');
        $this->putJson("/admin/warehouses/{$other->id}", ['name' => 'Managed'])->assertOk();

        $product = Product::create([
            'name' => 'Stock Product',
            'slug' => 'stock-product-'.Str::random(4),
        ]);
        WarehouseStock::create([
            'warehouse_id' => $main->id,
            'product_id' => $product->id,
            'on_hand' => 10,
            'reserved' => 0,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $other->id,
            'product_id' => $product->id,
            'on_hand' => 20,
            'reserved' => 0,
        ]);

        $this->postJson('/admin/warehouse-stock/adjust', [
            'warehouse_id' => $main->id,
            'product_id' => $product->id,
            'quantity' => 5,
        ])->assertForbidden();

        $stockAdjuster = Admin::create([
            'first_name' => 'Stock',
            'last_name' => 'Adjuster',
            'email' => 'stock-adjuster'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $stockAdjuster->givePermissionTo([
            $this->makePermission('warehouses.view'),
            $this->makePermission('warehouses.stock.adjust'),
        ]);

        $this->actingAs($stockAdjuster, 'admin-api');
        $this->postJson('/admin/warehouse-stock/adjust', [
            'warehouse_id' => $main->id,
            'product_id' => $product->id,
            'quantity' => 5,
        ])->assertOk();

        $this->actingAs($ownManager, 'admin-api');
        $this->getJson('/admin/warehouse-stock')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.warehouse_id', $main->id);

        $legacy = Admin::create([
            'first_name' => 'Legacy',
            'last_name' => 'Warehouse',
            'email' => 'legacy-warehouse'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $legacy->givePermissionTo($this->makePermission('production.warehouses.view'));

        $this->actingAs($legacy, 'admin-api');
        $this->getJson('/admin/warehouses')->assertForbidden();
    }

    public function test_department_detail_lists_roles_and_users(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $department = Department::create([
            'name' => 'تامین',
            'slug' => 'supply',
            'is_active' => true,
        ]);

        $role = Role::create([
            'name' => 'supplier-manager',
            'label' => 'مدیر تامین',
            'guard_name' => 'admin-api',
            'team_id' => null,
            'modules' => ['suppliers'],
        ]);

        $admin = Admin::create([
            'first_name' => 'Supplier',
            'last_name' => 'Admin',
            'email' => 'supplier'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $admin->assignRole($role);
        $admin->departments()->sync([$department->id]);

        $this->getJson("/admin/departments/{$department->id}")
            ->assertOk()
            ->assertJsonPath('data.roles.0.role', 'supplier-manager')
            ->assertJsonPath('data.roles.0.users.0.id', $admin->id);
    }

    protected function makeSeededRoleAdmin(string $roleName, string $email): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Role',
            'last_name' => 'Admin',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($roleName);

        return $admin;
    }

    public function test_manager_roles_cannot_access_cartables_or_take_leads(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);

        $teamLead = $this->makeSeededRoleAdmin('marketing-team-lead', 'team-lead-gate@example.com');
        $salesManager = $this->makeSeededRoleAdmin('sales-manager', 'sales-manager-gate@example.com');
        $crmManager = $this->makeSeededRoleAdmin('crm-manager', 'crm-manager-gate@example.com');
        $crmSpecialist = $this->makeSeededRoleAdmin('crm-specialist', 'crm-specialist-gate@example.com');
        $marketingSpecialist = $this->makeSeededRoleAdmin('marketing-specialist', 'marketing-specialist-gate@example.com');

        $marketingLead = Lead::create(['stage' => 'funnel_2_2']);
        $otherMarketingLead = Lead::create(['stage' => 'funnel_2_2']);
        $saleLead = Lead::create(['stage' => 'funnel_3']);
        $meeting = SalesMeeting::create([
            'lead_id' => $saleLead->id,
            'status' => 'scheduled',
        ]);

        // sady: marketing-team-lead — کارتابل و برداشت/گرفتن لید بسته، مدیریت و تخصیص باز
        $this->actingAs($teamLead, 'admin-api');
        $this->getJson('/admin/auth/permissions')
            ->assertOk()
            ->assertJsonPath('roles.0', 'marketing-team-lead');
        $this->getJson('/admin/leads/my')->assertForbidden();
        $this->postJson('/admin/leads/request')->assertForbidden();
        $this->postJson("/admin/leads/{$marketingLead->id}/take")->assertForbidden();
        $this->getJson("/admin/leads/{$marketingLead->id}")
            ->assertOk()
            ->assertJsonPath('data.can_take', false)
            ->assertJsonPath('data.can_assign', true);
        $this->getJson('/admin/leads?per_page=5')->assertOk();
        $this->getJson('/admin/leads/stats')->assertOk();

        // sady: sales-manager — کارتابل جلسات و برداشت/درخواست لید فروش بسته
        $this->actingAs($salesManager, 'admin-api');
        $this->getJson('/admin/auth/permissions')
            ->assertOk()
            ->assertJsonPath('roles.0', 'sales-manager');
        $this->getJson('/admin/leads/my')->assertForbidden();
        $this->getJson('/admin/sales-meetings/my')->assertForbidden();
        $this->getJson('/admin/sales-meetings/stats')->assertForbidden();
        $this->getJson('/admin/sales/request/brief')->assertForbidden();
        $this->postJson('/admin/sales/request')->assertForbidden();
        $this->postJson("/admin/sales-meetings/{$meeting->id}/take")->assertForbidden();
        $this->getJson('/admin/sales-meetings?per_page=100')
            ->assertOk()
            ->assertJsonFragment(['id' => $meeting->id, 'can_take' => false]);
        $this->getJson("/admin/leads/{$saleLead->id}")
            ->assertOk()
            ->assertJsonPath('data.can_take', false)
            ->assertJsonPath('data.can_assign', true);

        // sady: crm-manager — کارتابل CRM بسته، بقیه دسترسی‌ها باز
        $this->actingAs($crmManager, 'admin-api');
        $this->getJson('/admin/auth/permissions')
            ->assertOk()
            ->assertJsonPath('roles.0', 'crm-manager');
        $this->getJson('/admin/crm/leads/my')->assertForbidden();
        $this->getJson('/admin/crm/leads/stats')->assertForbidden();
        $this->getJson('/admin/leads?per_page=5')->assertOk();

        // sady: کارشناس‌ها همچنان به کارتابل‌های خود دسترسی دارند
        $this->actingAs($crmSpecialist, 'admin-api');
        $this->getJson('/admin/crm/leads/my')->assertOk();
        $this->getJson('/admin/crm/leads/stats')->assertOk();

        $this->actingAs($marketingSpecialist, 'admin-api');
        $this->getJson('/admin/leads/my')->assertOk();

        // sady: تخصیص لید به سرپرست تیم مارکتینگ مسدود است (can_assign حفظ شده)
        $assigner = Admin::create([
            'first_name' => 'Assign',
            'last_name' => 'Actor',
            'email' => 'assigner-gate@example.com',
            'password' => bcrypt('password'),
        ]);
        $assigner->givePermissionTo($this->makePermission('marketing.leads.prospector-head'));

        $this->actingAs($assigner, 'admin-api');
        $this->putJson("/admin/leads/{$otherMarketingLead->id}/assignee", [
            'assigned_admin_id' => $teamLead->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('assigned_admin_id');
    }
}
