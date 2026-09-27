<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            AdminSeeder::class,
            UnitOfMeasureSeeder::class,
            CategorySeeder::class,
            BundleCategorySeeder::class,
            BrandSeeder::class,
            ColorSeeder::class,
            ProductTagSeeder::class,
            BundleTagSeeder::class,
            ProductBadgeSeeder::class,
            BundleBadgeSeeder::class,
            SupplierSeeder::class,
            OperationSeeder::class,
            ExtraFeeSeeder::class,
            RejectionReasonSeeder::class,

            // Products & Bundles (always seeded - minimal data)
            ProductSeeder::class,
            BundleSeeder::class,
        ]);

        // Demo catalog data (products + bundle + inquiry quotes) only when enabled.
        if (env('APP_SEED_DEMO_DATA', false)) {
            $this->call(DemoCatalogSeeder::class);
        }
    }
}
