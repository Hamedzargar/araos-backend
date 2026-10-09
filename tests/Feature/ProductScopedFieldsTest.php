<?php

namespace Tests\Feature;

use App\Actions\Product\CreateProductAction;
use App\Actions\Product\UpdateProductAction;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\UnitOfMeasure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductScopedFieldsTest extends TestCase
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

    protected function makeUom(): UnitOfMeasure
    {
        return UnitOfMeasure::create(['name' => 'Count', 'symbol' => 'تعداد']);
    }

    protected function makeParent(array $overrides = []): Product
    {
        return (new CreateProductAction)->execute(array_merge([
            'name' => 'Parent',
            'slug' => 'p-'.Str::random(4),
            'unit_of_measure_id' => $this->makeUom()->id,
        ], $overrides));
    }

    protected function makeVariation(Product $parent, array $overrides = []): Product
    {
        return (new CreateProductAction)->execute(array_merge([
            'name' => 'Red',
            'slug' => 'r-'.Str::random(4),
            'parent_id' => $parent->id,
        ], $overrides));
    }

    public function test_variation_ignores_own_category_and_follows_root_parent(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $catA = Category::create(['name' => 'A', 'slug' => 'a-'.Str::random(4)]);
        $catB = Category::create(['name' => 'B', 'slug' => 'b-'.Str::random(4)]);

        $parent = Product::create(['name' => 'Parent', 'slug' => 'p-'.Str::random(4), 'category_id' => $catA->id]);
        $variation = Product::create([
            'name' => 'Red',
            'slug' => 'r-'.Str::random(4),
            'parent_id' => $parent->id,
            'category_id' => $catB->id, // stale own category
        ]);

        $inquiry = Inquiry::create([
            'product_id' => $variation->id,
            'is_manual' => true,
            'request_code' => Inquiry::generateRequestCode(),
            'status' => 'supplier_assignment',
        ]);

        // The variation's own category (B) is ignored; the root parent's (A) wins.
        $this->getJson("/admin/inquiries/{$inquiry->id}")
            ->assertOk()
            ->assertJsonPath('data.product.category.id', $catA->id);

        // Changing the parent's category is reflected on the inquiry.
        $parent->update(['category_id' => $catB->id]);

        $this->getJson("/admin/inquiries/{$inquiry->id}")
            ->assertOk()
            ->assertJsonPath('data.product.category.id', $catB->id);
    }

    public function test_create_and_update_do_not_store_category_on_variations(): void
    {
        $catA = Category::create(['name' => 'A', 'slug' => 'a-'.Str::random(4)]);
        $catB = Category::create(['name' => 'B', 'slug' => 'b-'.Str::random(4)]);

        $parent = $this->makeParent(['category_id' => $catA->id]);
        $variation = $this->makeVariation($parent, ['category_id' => $catB->id]);

        $this->assertNull($variation->fresh()->category_id);

        (new UpdateProductAction)->execute($variation, ['category_id' => $catB->id]);

        $this->assertNull($variation->fresh()->category_id);
    }

    public function test_sku_is_auto_generated_for_parent_and_variation(): void
    {
        $parent = $this->makeParent();
        $this->assertSame("ap-{$parent->id}-{$parent->id}", $parent->sku);

        $variation = $this->makeVariation($parent);
        $this->assertSame("ap-{$parent->id}-{$variation->id}", $variation->sku);
    }

    public function test_client_supplied_sku_is_ignored(): void
    {
        $parent = $this->makeParent(['sku' => 'CUSTOM-1']);

        $this->assertSame("ap-{$parent->id}-{$parent->id}", $parent->sku);
    }

    public function test_variation_uses_root_parent_featured_image(): void
    {
        Storage::fake('public');

        $parent = $this->makeParent();
        $parent->addMedia(UploadedFile::fake()->image('parent.jpg'))->toMediaCollection('featured_image');

        $variation = $this->makeVariation($parent);

        $this->assertNotNull($parent->resolvedFeaturedImageUrl());
        $this->assertSame($parent->resolvedFeaturedImageUrl(), $variation->resolvedFeaturedImageUrl());
        $this->assertSame($parent->resolvedFeaturedImageId(), $variation->resolvedFeaturedImageId());
    }
}
