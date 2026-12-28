<?php

use App\Models\Role;
use App\Models\RoleDashboardLayout;
use Illuminate\Database\Migrations\Migration;

/**
 * One-time rollout for the nine widgets added to the catalog after the initial
 * dashboard release. Appends each missing key to an existing super-admin layout
 * in catalog order with its default span, leaving existing entries and order
 * untouched. Fresh installs have no super-admin layout row during migrations;
 * DashboardWidgetSeeder then creates it from the full catalog.
 */
return new class extends Migration
{
    public function up(): void
    {
        $role = Role::query()
            ->where('name', 'super-admin')
            ->where('guard_name', 'admin-api')
            ->whereNull('team_id')
            ->first();

        if ($role === null) {
            return;
        }

        $layout = RoleDashboardLayout::query()->where('role_id', $role->id)->first();

        if ($layout === null) {
            return;
        }

        $appended = [
            'finance.payments.stats' => 'md',
            'finance.payments.table' => 'xl',
            'finance.credits.stats' => 'md',
            'supply_orders.stats' => 'md',
            'supply_orders.table' => 'xl',
            'operation_decisions.table' => 'xl',
            'leads.pool_stats' => 'md',
            'finance.coupon_budgets.stats' => 'md',
            'production.finalized_batches.table' => 'xl',
        ];

        $widgets = $layout->widgets ?? [];
        $existing = array_map(fn (array $widget): ?string => $widget['key'] ?? null, $widgets);
        $changed = false;

        foreach ($appended as $key => $size) {
            if (! in_array($key, $existing, true)) {
                $widgets[] = ['key' => $key, 'size' => $size];
                $changed = true;
            }
        }

        if ($changed) {
            $layout->update(['widgets' => $widgets]);
        }
    }

    public function down(): void
    {
        // One-way data append: removing keys here could delete widgets the
        // super-admin explicitly kept or reconfigured after the rollout.
    }
};
