<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Color;
use App\Models\Product;
use App\Models\UnitOfMeasure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductSlugTest extends TestCase
{
    use RefreshDatabase;

    protected int $mediaId;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('unit_of_measures')->insert([
            'id' => UnitOfMeasure::COUNT_ID,
            'name' => 'Count',
            'symbol' => 'تعداد',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Color::create(['name' => 'Red', 'hex' => '#FF0000', 'is_active' => true]);

        $this->mediaId = DB::table('media')->insertGetId([
            'collection_name' => 'uploads',
            'name' => 'featured.png',
            'file_name' => 'featured.png',
            'mime_type' => 'image/png',
            'disk' => 'public',
            'size' => 1024,
            'manipulations' => json_encode([]),
            'custom_properties' => json_encode([]),
            'generated_conversions' => json_encode([]),
            'responsive_images' => json_encode([]),
        ]);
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
        ])->assertCreated()->assertJsonPath('data.slug', 'red');

        $this->postJson('/admin/products', [
            'name' => 'Red',
            'slug' => 'red',
            'parent_id' => $parentB->id,
            'product_type' => 'general',
        ])->assertCreated()->assertJsonPath('data.slug', 'red-2');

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
            'featured_media_id' => $this->mediaId,
            'variations' => [['name' => 'Default', 'color_id' => Color::first()->id, 'is_active' => true]],
        ])->assertCreated()->assertJsonPath('data.slug', 'reusable');
    }

    public function test_slug_is_generated_from_name_when_omitted(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Product::create(['name' => 'Original', 'slug' => 'shared-name', 'product_type' => 'general']);

        $this->postJson('/admin/products', [
            'name' => 'Shared Name',
            'product_type' => 'general',
            'featured_media_id' => $this->mediaId,
            'variations' => [['name' => 'Default', 'color_id' => Color::first()->id, 'is_active' => true]],
        ])->assertCreated()->assertJsonPath('data.slug', 'shared-name-2');
    }

    public function test_product_show_returns_jalali_created_at(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = Product::create([
            'name' => 'Jalali Product',
            'slug' => 'jalali-product',
            'product_type' => 'general',
        ]);

        $this->getJson("/admin/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.created_at', \App\Support\JalaliDate::toJalaliDateTime($product->created_at))
            ->assertJsonPath('data.updated_at', \App\Support\JalaliDate::toJalaliDateTime($product->updated_at));
    }
}
