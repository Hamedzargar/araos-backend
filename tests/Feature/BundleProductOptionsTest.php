<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Product;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BundleProductOptionsTest extends TestCase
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

    protected function makeProduct(string $name, string $slug, ?int $parentId = null): Product
    {
        return Product::create([
            'name' => $name,
            'slug' => $slug,
            'product_type' => 'general',
            'parent_id' => $parentId,
            'is_active' => true,
        ]);
    }

    public function test_product_options_lists_only_variations_with_combined_name(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent Product', 'parent-product');
        $variation = $this->makeProduct('Red', 'parent-product-red', $parent->id);
        $this->makeProduct('Other Parent', 'other-parent');

        $this->getJson('/admin/bundles/product-options')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $variation->id)
            ->assertJsonPath('data.0.name', 'Parent Product - Red')
            ->assertJsonPath('data.0.parent_name', 'Parent Product')
            ->assertJsonPath('data.0.variation_name', 'Red')
            ->assertJsonStructure([
                'data' => [[
                    'id',
                    'name',
                    'product_type',
                    'is_brandable',
                    'can_be_branded',
                    'unit_of_measure' => ['id', 'name'],
                ]],
            ]);
    }

    public function test_product_options_search_matches_parent_name(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $alpha = $this->makeProduct('Alpha', 'alpha');
        $this->makeProduct('Red', 'alpha-red', $alpha->id);
        $beta = $this->makeProduct('Beta', 'beta');
        $this->makeProduct('Blue', 'beta-blue', $beta->id);

        $this->getJson('/admin/bundles/product-options?search=Alpha')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.variation_name', 'Red');
    }

    public function test_product_options_filters_by_brandable(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent Product', 'parent-product');
        $brandable = $this->makeProduct('Red', 'parent-product-red', $parent->id);
        $brandable->update(['is_brandable' => true]);
        $this->makeProduct('Blue', 'parent-product-blue', $parent->id);

        $this->getJson('/admin/bundles/product-options?is_brandable=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $brandable->id)
            ->assertJsonPath('data.0.can_be_branded', true);

        $this->getJson('/admin/bundles/product-options?is_brandable=0')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.variation_name', 'Blue');
    }

    public function test_product_options_filters_by_brandable_resolved_from_parent(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $brandableParent = $this->makeProduct('Customizable Parent', 'brandable-parent');
        $brandableParent->update(['is_brandable' => true]);
        $red = $this->makeProduct('Red', 'brandable-parent-red', $brandableParent->id);

        $plainParent = $this->makeProduct('Plain Parent', 'plain-parent');
        $blue = $this->makeProduct('Blue', 'plain-parent-blue', $plainParent->id);

        $this->getJson('/admin/bundles/product-options?is_brandable=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $red->id)
            ->assertJsonPath('data.0.is_brandable', true)
            ->assertJsonPath('data.0.can_be_branded', true);

        $this->getJson('/admin/bundles/product-options?is_brandable=0')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $blue->id)
            ->assertJsonPath('data.0.can_be_branded', false);
    }

    public function test_product_options_reports_has_files_flag(): void
    {
        Storage::fake('public');

        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parentWithFile = $this->makeProduct('Parent With File', 'parent-with-file');
        $parentWithFile->addMedia(UploadedFile::fake()->create('die-cut.pdf', 10))
            ->toMediaCollection('product-files');
        $withFile = $this->makeProduct('Red', 'parent-with-file-red', $parentWithFile->id);

        $parentWithoutFile = $this->makeProduct('Parent Without File', 'parent-without-file');
        $withoutFile = $this->makeProduct('Blue', 'parent-without-file-blue', $parentWithoutFile->id);

        $this->getJson('/admin/bundles/product-options')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $withFile->id, 'has_files' => true])
            ->assertJsonFragment(['id' => $withoutFile->id, 'has_files' => false]);
    }

    public function test_bundle_rejects_root_product_in_bom(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent Product', 'parent-product');

        $this->postJson('/admin/bundles', [
            'name' => 'Bundle',
            'bundle_type' => 'odm',
            'bom' => [['product_id' => $parent->id, 'quantity' => 1]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bom.0.product_id');
    }

    public function test_bundle_rejects_root_product_in_brandings(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent Product', 'parent-product');

        $this->postJson('/admin/bundles', [
            'name' => 'Bundle',
            'bundle_type' => 'odm',
            'brandings' => [['product_id' => $parent->id]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('brandings.0.product_id');
    }

    public function test_bundle_accepts_variation_in_bom(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct('Parent Product', 'parent-product');
        $variation = $this->makeProduct('Red', 'parent-product-red', $parent->id);

        $this->postJson('/admin/bundles', [
            'name' => 'Bundle',
            'bundle_type' => 'odm',
            'bom' => [['product_id' => $variation->id, 'quantity' => 1, 'check_mode' => 'mandatory']],
        ])->assertCreated();
    }
}
