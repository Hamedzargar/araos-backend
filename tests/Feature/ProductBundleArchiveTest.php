<?php

namespace Tests\Feature;

use App\Actions\Bundle\CreateBundleAction;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Customer;
use App\Models\CustomerUser;
use App\Models\Lead;
use App\Models\Product;
use App\Models\User;
use App\Support\SaleProductQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductBundleArchiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pricing.dollar_to_rial' => 1000000,
            'pricing.sale_method_rates' => [
                ['key' => 'online', 'label' => 'اینترنتی', 'rate' => 0.04],
            ],
        ]);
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

    protected function makeProduct(string $name, string $slug): Product
    {
        return Product::create([
            'name' => $name,
            'slug' => $slug.'-'.Str::random(4),
            'product_type' => 'general',
        ]);
    }

    protected function makeVariation(Product $parent, string $name): Product
    {
        return Product::create([
            'name' => $name,
            'slug' => Str::slug($parent->name.'-'.$name).'-'.Str::random(4),
            'product_type' => 'general',
            'parent_id' => $parent->getKey(),
        ]);
    }

    protected function makeBundle(Product $variation): Bundle
    {
        return (new CreateBundleAction)->execute([
            'name' => 'Bundle '.Str::random(4),
            'bundle_type' => 'odm',
            'bom' => [
                ['product_id' => $variation->getKey(), 'quantity' => 1],
            ],
        ]);
    }

    protected function makeLead(string $code = '12345'): Lead
    {
        $customer = Customer::create([
            'legal_name' => 'Test Co',
            'national_id' => '14008824060',
            'economic_code' => '15698',
        ]);

        $customer->addresses()->create([
            'address_name' => 'Default',
            'postal_code' => '1234567890',
            'is_default' => true,
        ]);

        $user = User::create([
            'first_name' => 'A',
            'last_name' => 'B',
            'phone_number' => '0912'.random_int(1000000, 9999999),
            'email' => 'u'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $customerUser = CustomerUser::create([
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'organizational_unit' => 'hr',
            'organizational_position' => 'manager',
        ]);

        return Lead::create([
            'customer_id' => $customer->id,
            'customer_user_id' => $customerUser->id,
            'stage' => 'funnel_4',
            'lead_code' => $code,
        ]);
    }

    public function test_product_delete_soft_deletes_variations(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');

        $this->postJson("/admin/products/{$parent->id}/archive")->assertOk();
        $this->deleteJson("/admin/products/{$parent->id}")->assertNoContent();

        $this->assertSoftDeleted('products', ['id' => $parent->id]);
        $this->assertSoftDeleted('products', ['id' => $variation->id]);
    }

    public function test_product_delete_requires_archive(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');

        $this->deleteJson("/admin/products/{$parent->id}")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'product_not_archived');

        $this->assertNotSoftDeleted('products', ['id' => $parent->id]);

        $this->postJson("/admin/products/{$parent->id}/archive")->assertOk();
        $this->deleteJson("/admin/products/{$parent->id}")->assertNoContent();

        $this->assertSoftDeleted('products', ['id' => $parent->id]);
        $this->assertSoftDeleted('products', ['id' => $variation->id]);
    }

    public function test_product_delete_is_blocked_when_used_in_bundle(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');
        $bundle = $this->makeBundle($variation);

        $this->postJson("/admin/products/{$parent->id}/archive")->assertOk();
        $bundle->refresh()->update(['is_archived' => false]);

        $this->deleteJson("/admin/products/{$parent->id}")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'product_in_bundles')
            ->assertJsonPath('error.details.bundles.0.id', $bundle->id);

        $this->assertNotSoftDeleted('products', ['id' => $parent->id]);
    }

    public function test_bundle_delete_requires_archive(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');
        $bundle = $this->makeBundle($variation);

        $this->deleteJson("/admin/bundles/{$bundle->id}")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'bundle_not_archived');

        $this->assertNotSoftDeleted('bundles', ['id' => $bundle->id]);

        $this->postJson("/admin/bundles/{$bundle->id}/archive")->assertOk();
        $this->deleteJson("/admin/bundles/{$bundle->id}")->assertNoContent();

        $this->assertSoftDeleted('bundles', ['id' => $bundle->id]);
    }

    public function test_only_super_admin_can_delete_products_and_bundles(): void
    {
        $this->makeAdmin();
        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');
        $bundle = $this->makeBundle($variation);

        $parent->update(['is_archived' => true]);
        $bundle->update(['is_archived' => true]);

        $manager = Admin::create([
            'first_name' => 'Product',
            'last_name' => 'Manager',
            'email' => 'manager'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $manager->givePermissionTo(Permission::firstOrCreate([
            'name' => 'products.manage',
            'guard_name' => 'admin-api',
        ]));
        $manager->givePermissionTo(Permission::firstOrCreate([
            'name' => 'bundles.manage',
            'guard_name' => 'admin-api',
        ]));

        $this->actingAs($manager, 'admin-api');

        $this->deleteJson("/admin/products/{$parent->id}")->assertForbidden();
        $this->deleteJson("/admin/bundles/{$bundle->id}")->assertForbidden();
    }

    public function test_super_admin_can_change_bundle_owner(): void
    {
        $superAdmin = $this->makeAdmin();
        $this->actingAs($superAdmin, 'admin-api');

        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');
        $bundle = $this->makeBundle($variation);

        $newOwner = $this->makeAdmin();

        $this->putJson("/admin/bundles/{$bundle->id}/owner", [
            'created_by' => $newOwner->id,
        ])->assertOk()
            ->assertJsonPath('data.created_by', $newOwner->id)
            ->assertJsonPath('data.creator.id', $newOwner->id);

        $this->assertSame($newOwner->id, $bundle->fresh()->created_by);
    }

    public function test_product_archive_cascades_to_variations_and_bundles(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');
        $bundle = $this->makeBundle($variation);

        $this->postJson("/admin/products/{$parent->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.is_archived', true);

        $this->assertTrue($parent->fresh()->is_archived);
        $this->assertTrue($variation->fresh()->is_archived);
        $this->assertTrue($bundle->fresh()->is_archived);

        $this->postJson("/admin/products/{$parent->id}/unarchive")
            ->assertOk()
            ->assertJsonPath('data.is_archived', false);

        $this->assertFalse($parent->fresh()->is_archived);
        $this->assertFalse($variation->fresh()->is_archived);
        $this->assertTrue($bundle->fresh()->is_archived);
    }

    public function test_bundle_unarchive_unarchives_its_products(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');
        $bundle = $this->makeBundle($variation);

        $this->postJson("/admin/products/{$parent->id}/archive")->assertOk();

        $this->assertTrue($bundle->fresh()->is_archived);
        $this->assertTrue($parent->fresh()->is_archived);
        $this->assertTrue($variation->fresh()->is_archived);

        $this->postJson("/admin/bundles/{$bundle->id}/unarchive")->assertOk();

        $this->assertFalse($bundle->fresh()->is_archived);
        $this->assertFalse($parent->fresh()->is_archived);
        $this->assertFalse($variation->fresh()->is_archived);
    }

    public function test_bundle_archive_and_unarchive_endpoints(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');
        $bundle = $this->makeBundle($variation);

        $this->postJson("/admin/bundles/{$bundle->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.is_archived', true);

        $this->assertTrue($bundle->fresh()->is_archived);

        $this->postJson("/admin/bundles/{$bundle->id}/unarchive")
            ->assertOk()
            ->assertJsonPath('data.is_archived', false);

        $this->assertFalse($bundle->fresh()->is_archived);
    }

    public function test_variation_operations_are_blocked(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');

        $this->postJson("/admin/products/{$variation->id}/archive")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'variation_operation_not_allowed');

        $this->postJson("/admin/products/{$variation->id}/unarchive")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'variation_operation_not_allowed');

        $this->deleteJson("/admin/products/{$variation->id}")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'variation_operation_not_allowed');
    }

    public function test_archived_product_excluded_from_product_options_and_bundle_validation(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');

        $this->postJson("/admin/products/{$parent->id}/archive")->assertOk();

        $this->getJson('/admin/bundles/product-options')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->postJson('/admin/bundles', [
            'name' => 'Bundle',
            'bundle_type' => 'odm',
            'bom' => [['product_id' => $variation->id, 'quantity' => 1]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bom.0.product_id');
    }

    public function test_archived_bundle_rejected_in_pre_invoice(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');
        $bundle = $this->makeBundle($variation);
        $this->makeLead('12345');

        $this->postJson("/admin/bundles/{$bundle->id}/archive")->assertOk();

        $this->postJson('/admin/pre-invoices', [
            'pre_invoice_code' => '12345',
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'online',
            'items' => [[
                'bundle_id' => $bundle->id,
                'quantity' => 100,
                'delivery_timing' => 'normal',
            ]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');
    }

    public function test_bundle_usage_endpoint_lists_bundles(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');
        $bundle = $this->makeBundle($variation);

        $this->getJson("/admin/products/{$parent->id}/bundle-usage")
            ->assertOk()
            ->assertJsonPath('data.0.id', $bundle->id)
            ->assertJsonPath('data.0.name', $bundle->name)
            ->assertJsonPath('data.0.roles.0', 'main');
    }

    public function test_is_active_removed_from_product_and_bundle_responses(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');
        $bundle = $this->makeBundle($variation);

        $this->getJson("/admin/products/{$parent->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.is_active')
            ->assertJsonPath('data.is_archived', false);

        $this->getJson("/admin/bundles/{$bundle->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.is_active')
            ->assertJsonPath('data.is_archived', false);
    }

    public function test_indexes_exclude_archived_by_default(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $activeProduct = $this->makeProduct('Active', 'active');
        $archivedProduct = $this->makeProduct('Archived', 'archived');
        $archivedProduct->update(['is_archived' => true]);

        $this->getJson('/admin/products')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeProduct->id);

        $this->getJson('/admin/products?archived=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $archivedProduct->id);

        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');
        $activeBundle = $this->makeBundle($variation);
        $archivedBundle = $this->makeBundle($variation);
        $archivedBundle->update(['is_archived' => true]);

        $this->getJson('/admin/bundles')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeBundle->id);

        $this->getJson('/admin/bundles?archived=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $archivedBundle->id);
    }

    public function test_sale_product_query_excludes_archived(): void
    {
        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');
        $variation->update(['is_archived' => true]);

        $ids = (new SaleProductQuery)->base()->pluck('id');

        $this->assertFalse($ids->contains($variation->id));
    }

    public function test_force_delete_is_blocked_for_products_and_bundles(): void
    {
        $parent = $this->makeProduct('Parent', 'parent');
        $variation = $this->makeVariation($parent, 'Red');
        $bundle = $this->makeBundle($variation);

        try {
            $parent->forceDelete();
            $this->fail('Product forceDelete should throw.');
        } catch (\RuntimeException) {
            // expected
        }

        try {
            $bundle->forceDelete();
            $this->fail('Bundle forceDelete should throw.');
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertNotNull($parent->fresh());
        $this->assertNotNull($bundle->fresh());
    }
}
