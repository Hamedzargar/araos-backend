<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Support\DashboardWidgetCatalog;
use Illuminate\Database\Seeder;

/**
 * Seeds the super-admin dashboard layout with every catalog widget in catalog
 * order (default spans). Never overwrites an existing layout, so manual
 * removals persist on re-run.
 */
class DashboardWidgetSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::where('name', 'super-admin')
            ->where('guard_name', 'admin-api')
            ->whereNull('team_id')
            ->first();

        if ($role === null) {
            $this->command?->warn('super-admin role not found; dashboard widget seeder skipped.');

            return;
        }

        if ($role->dashboardLayout()->exists()) {
            $this->command?->info('super-admin dashboard layout already configured; skipped.');

            return;
        }

        $widgets = collect(DashboardWidgetCatalog::widgets())
            ->map(fn (array $widget) => [
                'key' => $widget['key'],
                'size' => DashboardWidgetCatalog::defaultSize($widget),
            ])
            ->all();

        $role->dashboardLayout()->create(['widgets' => $widgets]);

        $this->command?->info('Super-admin dashboard layout seeded.');
    }
}
