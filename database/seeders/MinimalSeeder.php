<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class MinimalSeeder extends Seeder
{
    /**
     * Seed only the reference data required for a clean deployment.
     *
     * Excludes demo products, suppliers, bundles, inquiries and CRM flow data.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            AdminSeeder::class,
            AppSettingSeeder::class,
            UnitOfMeasureSeeder::class,
            CategorySeeder::class,
            BundleCategorySeeder::class,
            BrandSeeder::class,
            ColorSeeder::class,
            BundleTagSeeder::class,
            BundleBadgeSeeder::class,
            OperationSeeder::class,
            RejectionReasonSeeder::class,

            StateSeeder::class,
            CitySeeder::class,
            InputSourceSeeder::class,
            LeadCategorySeeder::class,
            CrmSlaStageSeeder::class,
            CrmDataRuleSeeder::class,
            CrmQualificationQuestionSeeder::class,
            ShowroomWeekdayHoursSeeder::class,
            ShowroomSlotSeeder::class,

            SupplierCategorySeeder::class,
            SupplierWorkAreaSeeder::class,
            WarehouseSeeder::class,
        ]);
    }
}
