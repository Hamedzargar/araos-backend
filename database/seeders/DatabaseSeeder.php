<?php

namespace Database\Seeders;

use Database\Seeders\Crm\CustomerVerificationSeeder;
use Database\Seeders\Crm\LeadAssignmentSeeder;
use Database\Seeders\Crm\LeadDeliverySeeder;
use Database\Seeders\Crm\LeadEvaluationSeeder;
use Database\Seeders\Crm\LeadFinalizeSeeder;
use Database\Seeders\Crm\LeadSeeder;
use Database\Seeders\Crm\SalesAssignmentSeeder;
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
            RoleSeeder::class,
            DashboardWidgetSeeder::class,
            AdminSeeder::class,
            RoleTestUsersSeeder::class,
            AppSettingSeeder::class,
            NotificationSettingSeeder::class,
            UnitOfMeasureSeeder::class,
            CategorySeeder::class,
            BundleCategorySeeder::class,
            BrandSeeder::class,
            ColorSeeder::class,
            BundleTagSeeder::class,
            BundleBadgeSeeder::class,
            RejectionReasonSeeder::class,

            // CRM / Marketing reference data
            StateSeeder::class,
            CitySeeder::class,
            InputSourceSeeder::class,
            LeadCategorySeeder::class,
            LeadOptionSeeder::class,
            CrmSlaStageSeeder::class,
            CrmDataRuleSeeder::class,
            CrmQualificationQuestionSeeder::class,
            ShowroomWeekdayHoursSeeder::class,
            ShowroomSlotSeeder::class,

            // Products, suppliers, pricing & bundles
            ProductSeeder::class,
            SupplierCategorySeeder::class,
            SupplierWorkAreaSeeder::class,
            SupplierSeeder::class,
            SupplierApprovalSeeder::class,
            ProductPricingSeeder::class,
            BundleSeeder::class,
            InquirySeeder::class,

            // CRM flow (step by step)
            LeadSeeder::class,
            CustomerVerificationSeeder::class,
            LeadEvaluationSeeder::class,
            LeadAssignmentSeeder::class,
            LeadDeliverySeeder::class,
            SalesAssignmentSeeder::class,
            LeadFinalizeSeeder::class,

            // Warehouse (main) for production
            WarehouseSeeder::class,
        ]);

        // Demo catalog data (products + bundle + inquiry quotes) only when enabled.
        if (env('APP_SEED_DEMO_DATA', false)) {
            $this->call(DemoCatalogSeeder::class);
        }
    }
}
