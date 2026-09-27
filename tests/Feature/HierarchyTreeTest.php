<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Brand;
use App\Models\BundleCategory;
use App\Models\Category;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HierarchyTreeTest extends TestCase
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

    /**
     * @param  class-string<Model>  $model
     */
    protected function seedTree(string $model): void
    {
        $root = $model::create(['name' => 'Root', 'slug' => 'root']);
        $child = $model::create(['name' => 'Child', 'slug' => 'child', 'parent_id' => $root->id]);
        $model::create(['name' => 'Grandchild', 'slug' => 'grandchild', 'parent_id' => $child->id]);
        $model::create(['name' => 'Second Root', 'slug' => 'second-root']);
    }

    protected function assertRootsOnlyTree(string $route): void
    {
        $response = $this->getJson("{$route}?tree=true")->assertOk();

        $items = $response->json('data');

        $this->assertCount(2, $items, "{$route} tree must return top-level roots only");

        foreach ($items as $item) {
            $this->assertNull($item['parent_id'], "{$route} tree must not return child nodes at the top level");
        }

        $root = collect($items)->firstWhere('name', 'Root');

        $this->assertNotNull($root);
        $this->assertCount(1, $root['children'], "{$route} tree must nest children");
        $this->assertSame('Child', $root['children'][0]['name']);
        $this->assertCount(1, $root['children'][0]['children'], "{$route} tree must nest grandchildren");
        $this->assertSame('Grandchild', $root['children'][0]['children'][0]['name']);
    }

    public function test_product_categories_tree_returns_roots_with_nested_children(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $this->seedTree(Category::class);

        $this->assertRootsOnlyTree('/admin/product-categories');
    }

    public function test_bundle_categories_tree_returns_roots_with_nested_children(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $this->seedTree(BundleCategory::class);

        $this->assertRootsOnlyTree('/admin/bundle-categories');
    }

    public function test_product_brands_tree_returns_roots_with_nested_children(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $this->seedTree(Brand::class);

        $this->assertRootsOnlyTree('/admin/product-brands');
    }
}
