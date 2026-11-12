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
use Database\Seeders\ProductPricingSeeder;
use Database\Seeders\ProductSeeder;
use Database\Seeders\SupplierApprovalSeeder;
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
            OperationSeeder::class,
            ProductSeeder::class,
            SupplierSeeder::class,
            SupplierApprovalSeeder::class,
            ProductPricingSeeder::class,
            BundleSeeder::class,
        ]);
    }

    public function test_seeded_bundles_are_sellable_and_follow_the_bom_rules(): void
    {
        $this->seedCatalog();

        $bundles = Bundle::whereIn('slug', [
            'mohana',
            'chele-neshin',
            'arama',
            'shab-avaz',
            'simple-package',
        ])->get()->keyBy('slug');

        $this->assertCount(5, $bundles);

        foreach ($bundles as $slug => $bundle) {
            $this->assertTrue((bool) $bundle->is_sellable, "[{$slug}] should be sellable.");
            $this->assertNotNull($bundle->supply_price_dollar, "[{$slug}] has no supply price.");
            $this->assertNotNull($bundle->sale_price_dollar, "[{$slug}] has no sale price.");
            $this->assertNotNull($bundle->bundle_price);
            $this->assertGreaterThanOrEqual(30, (float) $bundle->profit_margin);
            $this->assertNotNull($bundle->assemble_time);
            $this->assertNotNull($bundle->extra_fees);

            $this->assertGreaterThanOrEqual(
                1,
                $bundle->bomItems()->where('check_mode', 'mandatory')->count(),
                "[{$slug}] needs at least one mandatory BOM item."
            );

            foreach ($bundle->bomItems()->with('product.parent')->get() as $item) {
                $this->assertFalse(
                    $item->product->resolveIsBrandable(),
                    "[{$slug}] BOM product must be non-brandable."
                );
            }

            foreach ($bundle->brandings()->with('product.parent')->get() as $branding) {
                $this->assertTrue(
                    $branding->product->resolveIsBrandable(),
                    "[{$slug}] branding product must be brandable."
                );
            }
        }

        $this->assertSame(0, $bundles['mohana']->bomItems()->whereNotNull('change_type')->count());
        $this->assertSame(0, $bundles['chele-neshin']->bomItems()->whereNotNull('change_type')->count());
        $this->assertSame(1, $bundles['arama']->bomItems()->where('change_type', 'alternative')->count());
        $this->assertSame(1, $bundles['shab-avaz']->bomItems()->where('change_type', 'alternative')->count());
        $this->assertSame(1, $bundles['shab-avaz']->bomItems()->where('change_type', 'custom_design')->count());
        $this->assertSame(0, $bundles['simple-package']->bomItems()->whereNotNull('change_type')->count());
        $this->assertSame(0, $bundles['simple-package']->brandings()->count());
    }

    public function test_archived_bundle_is_not_active(): void
    {
        $this->seedCatalog();

        $bundle = Bundle::where('slug', 'simple-package')->firstOrFail();
        $bundle->update(['is_active' => false, 'is_archived' => true]);

        $this->assertFalse((bool) $bundle->fresh()->is_active);
        $this->assertTrue((bool) $bundle->fresh()->is_archived);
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

        $bundle = Bundle::where('slug', 'arama')->firstOrFail();

        $this->getJson("/admin/bundles/{$bundle->id}")
            ->assertOk()
            ->assertJsonPath('data.bom.0.product.category', fn ($category) => $category !== null)
            ->assertJsonPath('data.bom.0.product.category_path', fn ($path) => is_string($path) && $path !== '')
            ->assertJsonPath('data.bom.0.product.name', fn ($name) => str_contains($name, ' - '))
            ->assertJsonPath('data.bom.1.alternatives.0.product.name', fn ($name) => is_string($name) && $name !== '')
            ->assertJsonPath('data.bom.1.alternatives.0.product.category', fn ($category) => $category !== null);
    }
}
