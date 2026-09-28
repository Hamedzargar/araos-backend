<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Product;
use App\Models\UnitOfMeasure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductSlugTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        UnitOfMeasure::create(['name' => 'Count', 'symbol' => 'تعداد']);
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

    public function test_duplicate_variation_slugs_across_parents_are_auto_suffixed(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parentA = Product::create(['name' => 'Parent A', 'slug' => 'parent-a', 'product_type' => 'general']);
        $parentB = Product::create(['name' => 'Parent B', 'slug' => 'parent-b', 'product_type' => 'general']);

        $this->postJson('/admin/products', [
            'name' => 'Red',
            'slug' => 'red',
            'parent_id' => $parentA->id,
            'product_type' => 'general',
        ])->assertCreated()->assertJsonPath('product.slug', 'red');

        $this->postJson('/admin/products', [
            'name' => 'Red',
            'slug' => 'red',
            'parent_id' => $parentB->id,
            'product_type' => 'general',
        ])->assertCreated()->assertJsonPath('product.slug', 'red-2');

        $this->assertDatabaseHas('products', ['slug' => 'red']);
        $this->assertDatabaseHas('products', ['slug' => 'red-2']);
    }

    public function test_soft_deleted_product_releases_its_slug(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $deleted = Product::create(['name' => 'Old', 'slug' => 'reusable', 'product_type' => 'general']);
        $deleted->delete();

        $this->postJson('/admin/products', [
            'name' => 'New',
            'slug' => 'reusable',
            'product_type' => 'general',
        ])->assertCreated()->assertJsonPath('product.slug', 'reusable');
    }

    public function test_slug_is_generated_from_name_when_omitted(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Product::create(['name' => 'Original', 'slug' => 'shared-name', 'product_type' => 'general']);

        $this->postJson('/admin/products', [
            'name' => 'Shared Name',
            'product_type' => 'general',
        ])->assertCreated()->assertJsonPath('product.slug', 'shared-name-2');
    }
}
