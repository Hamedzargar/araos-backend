<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Bundle;
use Database\Seeders\AdminSeeder;
use Database\Seeders\BrandSeeder;
use Database\Seeders\BundleBadgeSeeder;
use Database\Seeders\BundleCategorySeeder;
use Database\Seeders\BundleSeeder;
use Database\Seeders\BundleTagSeeder;
use Database\Seeders\CategorySeeder;
use Database\Seeders\ColorSeeder;
use Database\Seeders\DemoCatalogSeeder;
use Database\Seeders\OperationSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\ProductSeeder;
use Database\Seeders\SupplierSeeder;
use Database\Seeders\UnitOfMeasureSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class SellableCatalogSeederTest extends TestCase
{
    use DatabaseMigrations;

    protected function seedCatalog(): void
    {
        $this->seed([
            PermissionSeeder::class,
            AdminSeeder::class,
            UnitOfMeasureSeeder::class,
            CategorySeeder::class,
            BundleCategorySeeder::class,
            BrandSeeder::class,
            ColorSeeder::class,
            BundleTagSeeder::class,
            BundleBadgeSeeder::class,
            SupplierSeeder::class,
            OperationSeeder::class,
            ProductSeeder::class,
            BundleSeeder::class,
        ]);
    }

    public function test_seeded_active_bundles_are_sellable_through_the_flow(): void
    {
        $this->seedCatalog();

        foreach (['sample-bundle', 'sample-bundle-oem'] as $slug) {
            $bundle = Bundle::where('slug', $slug)->firstOrFail();

            $this->assertTrue(
                (bool) $bundle->is_sellable,
                "Bundle [{$slug}] should be sellable but is not."
            );

            $this->assertNotNull($bundle->supply_price_dollar, "Bundle [{$slug}] has no supply price.");
            $this->assertNotNull($bundle->sale_price_dollar, "Bundle [{$slug}] has no sale price.");
            $this->assertNotNull($bundle->bundle_price);
            $this->assertGreaterThanOrEqual(30, (float) $bundle->profit_margin);
            $this->assertNotNull($bundle->assemble_time);
            $this->assertNotNull($bundle->extra_fees);

            // Shape coverage for the cart/selection flow.
            $this->assertGreaterThanOrEqual(2, $bundle->rootBomItems()->count(), "[{$slug}] should have multiple root nodes.");
            $this->assertGreaterThanOrEqual(1, $bundle->bomItems()->whereNotNull('parent_id')->count(), "[{$slug}] should have a subnode.");
            $this->assertGreaterThanOrEqual(1, $bundle->bomItems()->where('change_type', 'alternative')->count(), "[{$slug}] should have an alternative node.");
            $this->assertGreaterThanOrEqual(1, $bundle->bomItems()->where('change_type', 'custom_design')->count(), "[{$slug}] should have a custom_design node.");
            $this->assertGreaterThanOrEqual(2, $bundle->brandings()->count(), "[{$slug}] should have two brandings.");
        }
    }

    public function test_archived_bundle_is_not_sellable(): void
    {
        $this->seedCatalog();

        $archived = Bundle::where('slug', 'sample-bundle-archived')->firstOrFail();

        $this->assertFalse((bool) $archived->is_sellable);
    }

    public function test_demo_catalog_bundle_is_sellable_and_shaped(): void
    {
        $this->seedCatalog();
        $this->seed(DemoCatalogSeeder::class);

        $bundle = Bundle::where('slug', 'starter-promo-pack')->firstOrFail();

        $this->assertTrue((bool) $bundle->is_sellable);
        $this->assertGreaterThanOrEqual(2, $bundle->rootBomItems()->count());
        $this->assertGreaterThanOrEqual(1, $bundle->bomItems()->whereNotNull('parent_id')->count());
        $this->assertGreaterThanOrEqual(1, $bundle->bomItems()->where('change_type', 'alternative')->count());
        $this->assertGreaterThanOrEqual(1, $bundle->bomItems()->where('change_type', 'custom_design')->count());
        $this->assertGreaterThanOrEqual(2, $bundle->brandings()->count());
    }

    public function test_bundle_show_exposes_bom_product_category_and_parent_name(): void
    {
        $this->seedCatalog();
        $this->actingAs(Admin::firstOrFail(), 'admin-api');

        $bundle = Bundle::where('slug', 'sample-bundle')->firstOrFail();

        $this->getJson("/admin/bundles/{$bundle->id}")
            ->assertOk()
            ->assertJsonPath('bundle.bom.0.product.category', fn ($category) => $category !== null)
            ->assertJsonPath('bundle.bom.0.product.category_path', fn ($path) => is_string($path) && $path !== '')
            // BOM products are variations, so the parent name is appended.
            ->assertJsonPath('bundle.bom.0.product.name', fn ($name) => str_contains($name, ' - '))
            // Alternatives carry the alternative product itself (name + category).
            ->assertJsonPath('bundle.bom.0.children.0.alternatives.0.product.name', fn ($name) => is_string($name) && $name !== '')
            ->assertJsonPath('bundle.bom.0.children.0.alternatives.0.product.category', fn ($category) => $category !== null);
    }
}
