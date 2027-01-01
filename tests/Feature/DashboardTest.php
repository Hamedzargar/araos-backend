<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Role;
use App\Models\RoleDashboardLayout;
use App\Models\User;
use App\Support\DashboardWidgetCatalog;
use Carbon\CarbonImmutable;
use Database\Seeders\DashboardWidgetSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdminWithRoles(array $roles = [], array $directPermissions = [], bool $superAdmin = false): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Dash',
            'last_name' => 'Admin',
            'email' => 'dash'.Str::random(8).'@example.com',
            'password' => bcrypt('password'),
        ]);

        if ($superAdmin) {
            $roles[] = $this->makeRole('super-admin')->name;
        }

        foreach ($roles as $roleName) {
            $admin->assignRole(Role::where('name', $roleName)->where('guard_name', 'admin-api')->firstOrFail());
        }

        foreach ($directPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin-api']);
            $admin->givePermissionTo($permission);
        }

        return $admin;
    }

    protected function makeRole(string $name, array $permissions = []): Role
    {
        $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'admin-api']);

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin-api']);
        }

        if ($permissions !== []) {
            $role->givePermissionTo($permissions);
        }

        return $role->fresh();
    }

    protected function makeLead(string $stage = 'lead'): Lead
    {
        $customer = Customer::create([
            'legal_name' => 'Lead Customer '.Str::random(6),
            'trade_name' => 'Lead Customer '.Str::random(6),
        ]);
        $user = User::create([
            'first_name' => 'Contact',
            'last_name' => 'Person',
            'phone_number' => '09'.random_int(100000000, 999999999),
            'email' => 'contact'.Str::random(6).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $contact = $customer->customerUsers()->create([
            'user_id' => $user->id,
            'organizational_unit' => 'marketing',
            'is_default' => true,
        ]);

        return Lead::create([
            'customer_id' => $customer->id,
            'customer_user_id' => $contact->id,
            'stage' => $stage,
        ]);
    }

    protected function makeInvoice(Lead $lead, string $status = 'pre_invoice'): Invoice
    {
        return Invoice::create([
            'lead_id' => $lead->id,
            'pre_invoice_code' => (string) random_int(10000, 99999),
            'customer_id' => $lead->customer_id,
            'status' => $status,
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'internal',
            'payment_mode' => 'full',
            'total' => 1000000,
        ]);
    }

    public function test_dashboard_endpoints_require_authentication(): void
    {
        $this->getJson('/admin/dashboard')->assertUnauthorized();
        $this->getJson('/admin/widgets/dashboard')->assertUnauthorized();
    }

    public function test_widget_catalog_is_available_to_any_authenticated_admin(): void
    {
        $this->actingAs($this->makeAdminWithRoles(), 'admin-api');

        $response = $this->getJson('/admin/widgets/dashboard')
            ->assertOk()
            ->assertJsonPath('data.widgets.0.key', 'leads.stats')
            ->assertJsonPath('meta.spans.sm', 3)
            ->assertJsonPath('meta.spans.xl', 12)
            ->assertJsonStructure([
                'data' => [
                    'widgets' => [
                        ['key', 'label', 'type', 'required_permissions', 'default_span', 'allowed_spans', 'data_endpoint', 'notes'],
                    ],
                ],
                'meta' => ['spans'],
            ]);

        $widgets = collect($response->json('data.widgets'))->keyBy('key');

        foreach ([
            'finance.payments.stats' => 'metric',
            'finance.payments.table' => 'table',
            'finance.credits.stats' => 'metric',
            'supply_orders.stats' => 'metric',
            'supply_orders.table' => 'table',
            'operation_decisions.table' => 'table',
            'leads.pool_stats' => 'metric',
            'finance.coupon_budgets.stats' => 'metric',
            'production.finalized_batches.table' => 'table',
        ] as $key => $type) {
            $this->assertTrue($widgets->has($key), "Missing widget {$key}");
            $this->assertSame($type, $widgets->get($key)['type']);
        }
    }

    public function test_role_dashboard_read_permissions_and_unknown_role(): void
    {
        $role = $this->makeRole('marketing-viewer', ['marketing.leads.view']);

        $viewer = $this->makeAdminWithRoles([], ['admins.roles.view']);
        $this->actingAs($viewer, 'admin-api');

        $this->getJson("/admin/roles/{$role->id}/dashboard")
            ->assertOk()
            ->assertJsonPath('data.role_id', $role->id)
            ->assertJsonPath('data.role_name', 'marketing-viewer')
            ->assertJsonPath('data.configured', false)
            ->assertJsonPath('data.widgets', []);

        $this->putJson("/admin/roles/{$role->id}/dashboard", [
            'widgets' => [['key' => 'leads.stats']],
        ])->assertForbidden();

        $this->actingAs($this->makeAdminWithRoles(), 'admin-api');
        $this->getJson("/admin/roles/{$role->id}/dashboard")->assertForbidden();

        $this->actingAs($this->makeAdminWithRoles([], [], true), 'admin-api');
        $this->getJson('/admin/roles/999999/dashboard')->assertNotFound();
    }

    public function test_excluded_roles_never_receive_cartable_and_sales_meeting_widgets(): void
    {
        $crmRole = $this->makeRole('crm-manager', ['crm.leads.cartable.manage.own']);
        $salesRole = $this->makeRole('sales-manager', ['sales.leads.super-negotiator']);

        $crmCartableStats = DashboardWidgetCatalog::find('crm.cartable.stats');
        $crmCartableTable = DashboardWidgetCatalog::find('crm.cartable.table');
        $salesMeetingsStats = DashboardWidgetCatalog::find('sales_meetings.stats');

        $this->assertSame(['crm-manager'], $crmCartableStats['excluded_roles']);
        $this->assertSame(['crm-manager'], $crmCartableTable['excluded_roles']);
        $this->assertSame(['sales-manager'], $salesMeetingsStats['excluded_roles']);

        $this->assertFalse(DashboardWidgetCatalog::roleSatisfies($crmRole, $crmCartableStats));
        $this->assertFalse(DashboardWidgetCatalog::roleSatisfies($crmRole, $crmCartableTable));
        $this->assertFalse(DashboardWidgetCatalog::roleSatisfies($salesRole, $salesMeetingsStats));

        $crmAdmin = $this->makeAdminWithRoles(['crm-manager']);
        $salesAdmin = $this->makeAdminWithRoles(['sales-manager']);

        $this->assertFalse(DashboardWidgetCatalog::adminSatisfies($crmAdmin, $crmCartableStats));
        $this->assertFalse(DashboardWidgetCatalog::adminSatisfies($crmAdmin, $crmCartableTable));
        $this->assertFalse(DashboardWidgetCatalog::adminSatisfies($salesAdmin, $salesMeetingsStats));

        // sady: ذخیره ویجت مستثنا برای این نقش‌ها در تنظیمات داشبورد رد می‌شود
        $this->actingAs($this->makeAdminWithRoles([], ['admins.roles.assign']), 'admin-api');
        $this->putJson("/admin/roles/{$crmRole->id}/dashboard", [
            'widgets' => [['key' => 'crm.cartable.stats']],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['widgets.0.key']);

        $this->putJson("/admin/roles/{$salesRole->id}/dashboard", [
            'widgets' => [['key' => 'sales_meetings.stats']],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['widgets.0.key']);

        // sady: حتی اگر در لایوت ذخیره‌شده مانده باشد، در خواندن حذف می‌شود
        $crmRole->dashboardLayout()->create(['widgets' => [
            ['key' => 'crm.cartable.stats', 'size' => 'md'],
            ['key' => 'leads.stats', 'size' => 'md'],
        ]]);

        $this->actingAs($crmAdmin, 'admin-api');
        $this->getJson('/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.widgets', [
                ['key' => 'leads.stats', 'size' => 'md'],
            ]);

        // سوپر‌ادمین از exclusion مستثناست
        $this->assertTrue(DashboardWidgetCatalog::roleSatisfies($this->makeRole('super-admin'), $crmCartableStats));
    }

    public function test_saving_role_dashboard_defaults_size_and_persists_order(): void
    {
        $role = $this->makeRole('marketing-viewer', ['marketing.leads.view']);
        $this->actingAs($this->makeAdminWithRoles([], ['admins.roles.assign']), 'admin-api');

        $this->putJson("/admin/roles/{$role->id}/dashboard", [
            'widgets' => [
                ['key' => 'leads.trend', 'size' => 'xl'],
                ['key' => 'leads.stats'],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.widgets.0.key', 'leads.trend')
            ->assertJsonPath('data.widgets.0.size', 'xl')
            ->assertJsonPath('data.widgets.1.key', 'leads.stats')
            ->assertJsonPath('data.widgets.1.size', 'md');

        $this->getJson("/admin/roles/{$role->id}/dashboard")
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.widgets.0.key', 'leads.trend');
    }

    public function test_role_dashboard_validation_rejects_invalid_widgets(): void
    {
        $role = $this->makeRole('marketing-viewer', ['marketing.leads.view']);
        $this->actingAs($this->makeAdminWithRoles([], ['admins.roles.assign']), 'admin-api');

        $this->putJson("/admin/roles/{$role->id}/dashboard", [
            'widgets' => [['key' => 'unknown.widget']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['widgets.0.key']);

        $this->putJson("/admin/roles/{$role->id}/dashboard", [
            'widgets' => [
                ['key' => 'leads.stats'],
                ['key' => 'leads.stats'],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['widgets.1.key']);

        $this->putJson("/admin/roles/{$role->id}/dashboard", [
            'widgets' => [['key' => 'leads.stats', 'size' => 'sm']],
        ])->assertOk();

        $this->putJson("/admin/roles/{$role->id}/dashboard", [
            'widgets' => [['key' => 'leads.stats', 'size' => 'huge']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['widgets.0.size']);

        $this->putJson("/admin/roles/{$role->id}/dashboard", [
            'widgets' => [['key' => 'suppliers.stats', 'size' => 'sm']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['widgets.0.size']);

        $this->putJson("/admin/roles/{$role->id}/dashboard", [
            'widgets' => [['key' => 'finance.approval_queue.table']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['widgets.0.key']);

        $ownRole = $this->makeRole('leads-own-role', ['marketing.leads.manage.own']);
        $this->putJson("/admin/roles/{$ownRole->id}/dashboard", [
            'widgets' => [['key' => 'leads.stats']],
        ])->assertOk()->assertJsonPath('data.configured', true);
    }

    public function test_saved_empty_layout_is_distinct_from_unconfigured_and_can_be_reset(): void
    {
        $role = $this->makeRole('empty-role', ['marketing.leads.view']);
        $this->actingAs($this->makeAdminWithRoles([], ['admins.roles.assign']), 'admin-api');

        $this->putJson("/admin/roles/{$role->id}/dashboard", ['widgets' => []])
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.widgets', []);

        $this->getJson("/admin/roles/{$role->id}/dashboard")
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.widgets', []);

        $viewer = $this->makeAdminWithRoles(['empty-role']);
        $this->actingAs($viewer, 'admin-api');
        $this->getJson('/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.widgets', []);

        $this->actingAs($this->makeAdminWithRoles([], ['admins.roles.assign']), 'admin-api');

        $this->deleteJson("/admin/roles/{$role->id}/dashboard")
            ->assertOk()
            ->assertJsonPath('data.configured', false)
            ->assertJsonPath('data.widgets', []);

        $this->assertDatabaseMissing('role_dashboard_layouts', ['role_id' => $role->id]);

        $this->actingAs($viewer, 'admin-api');
        $this->getJson('/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.configured', false)
            ->assertJsonPath('data.widgets', []);
    }

    public function test_dashboard_resolution_unions_roles_filters_permissions_and_drops_unknown_keys(): void
    {
        $roleA = $this->makeRole('role-a', ['marketing.leads.view']);
        $roleB = $this->makeRole('role-b', ['marketing.leads.view']);
        $unconfigured = $this->makeRole('role-unconfigured', ['marketing.leads.view']);
        $this->makeAdminWithRoles(['role-unconfigured']);

        $roleA->dashboardLayout()->create(['widgets' => [
            ['key' => 'leads.stats', 'size' => 'sm'],
            ['key' => 'leads.trend', 'size' => 'lg'],
        ]]);

        $roleB->dashboardLayout()->create(['widgets' => [
            ['key' => 'leads.trend', 'size' => 'sm'],
            ['key' => 'leads.table', 'size' => 'lg'],
            ['key' => 'leads.stats', 'size' => 'xl'],
        ]]);

        $viewer = $this->makeAdminWithRoles(['role-a', 'role-b']);
        $this->actingAs($viewer, 'admin-api');

        $this->getJson('/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.widgets', [
                ['key' => 'leads.stats', 'size' => 'sm'],
                ['key' => 'leads.trend', 'size' => 'lg'],
                ['key' => 'leads.table', 'size' => 'lg'],
            ]);

        $this->actingAs($this->makeAdminWithRoles(['role-unconfigured']), 'admin-api');
        $this->getJson('/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.configured', false)
            ->assertJsonPath('data.widgets', []);

        // Viewer only satisfies permissions directly; stale keys and unpermitted
        // widgets are omitted at read time.
        $roleC = $this->makeRole('role-c');
        RoleDashboardLayout::create([
            'role_id' => $roleC->id,
            'widgets' => [
                ['key' => 'finance.approval_queue.table', 'size' => 'xl'],
                ['key' => 'leads.by_stage', 'size' => 'lg'],
                ['key' => 'ghost.widget', 'size' => 'sm'],
            ],
        ]);

        $directViewer = $this->makeAdminWithRoles(['role-c'], ['marketing.leads.view']);
        $this->actingAs($directViewer, 'admin-api');

        $this->getJson('/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.widgets', [
                ['key' => 'leads.by_stage', 'size' => 'lg'],
            ]);

        // `.own` permissions satisfy the widget at read time as well.
        $ownRole = $this->makeRole('own-role');
        $ownRole->dashboardLayout()->create(['widgets' => [
            ['key' => 'leads.stats', 'size' => 'md'],
        ]]);
        $ownViewer = $this->makeAdminWithRoles(['own-role'], ['marketing.leads.view.own']);
        $this->actingAs($ownViewer, 'admin-api');

        $this->getJson('/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.widgets', [
                ['key' => 'leads.stats', 'size' => 'md'],
            ]);
    }

    public function test_super_admin_seeder_is_idempotent_and_does_not_restore_removed_widgets(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(DashboardWidgetSeeder::class);

        $superRole = Role::where('name', 'super-admin')->where('guard_name', 'admin-api')->firstOrFail();
        $layout = $superRole->dashboardLayout()->firstOrFail();
        $catalogKeys = array_keys(config('dashboard_widgets.widgets'));

        $this->assertSame($catalogKeys, array_column($layout->widgets, 'key'));

        $superAdmin = $this->makeAdminWithRoles(['super-admin']);
        $this->actingAs($superAdmin, 'admin-api');

        $this->getJson('/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonCount(count($catalogKeys), 'data.widgets')
            ->assertJsonPath('data.widgets.0.key', $catalogKeys[0]);

        // Removing a widget persists across re-runs of the seeder.
        $remaining = array_slice($layout->widgets, 1);
        $layout->update(['widgets' => $remaining]);

        $this->seed(DashboardWidgetSeeder::class);

        $this->assertSame(
            array_column($remaining, 'key'),
            array_column($superRole->dashboardLayout()->firstOrFail()->widgets, 'key'),
        );

        // Super-admin sees the stored layout as-is (no fallback for a saved-empty layout).
        $layout->update(['widgets' => []]);
        $this->getJson('/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.widgets', []);
    }

    public function test_follow_up_migration_appends_new_widgets_without_reordering_super_admin_layout(): void
    {
        $superRole = $this->makeRole('super-admin');
        $layout = $superRole->dashboardLayout()->create([
            'widgets' => [
                ['key' => 'leads.table', 'size' => 'lg'],
                ['key' => 'leads.stats', 'size' => 'sm'],
            ],
        ]);

        $migration = require database_path('migrations/2026_12_28_000006_append_dashboard_widgets_to_super_admin_layout.php');
        $migration->up();
        $migration->up();

        $widgets = $layout->fresh()->widgets;

        $this->assertSame([
            'leads.table',
            'leads.stats',
            'finance.payments.stats',
            'finance.payments.table',
            'finance.credits.stats',
            'supply_orders.stats',
            'supply_orders.table',
            'operation_decisions.table',
            'leads.pool_stats',
            'finance.coupon_budgets.stats',
            'production.finalized_batches.table',
        ], array_column($widgets, 'key'));
        $this->assertSame(['key' => 'leads.table', 'size' => 'lg'], $widgets[0]);
        $this->assertSame(['key' => 'finance.payments.stats', 'size' => 'md'], $widgets[2]);
    }

    public function test_leads_trend_returns_zero_filled_bucket_series(): void
    {
        $leadOne = $this->makeLead();
        $leadTwo = $this->makeLead();

        Lead::whereKey($leadOne->id)->update(['created_at' => CarbonImmutable::parse('2026-01-10 10:00:00', 'UTC')]);
        Lead::whereKey($leadTwo->id)->update(['created_at' => CarbonImmutable::parse('2026-01-11 12:00:00', 'UTC')]);

        $this->actingAs($this->makeAdminWithRoles([], ['marketing.leads.view']), 'admin-api');

        $this->getJson('/admin/leads/trend?from=2026-01-10&to=2026-01-12&bucket=day')
            ->assertOk()
            ->assertJsonPath('data.bucket', 'day')
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.series', [
                ['bucket' => '2026-01-10', 'total' => 1],
                ['bucket' => '2026-01-11', 'total' => 1],
                ['bucket' => '2026-01-12', 'total' => 0],
            ]);

        $this->getJson('/admin/leads/trend?from=2026-01-10&to=2026-01-12&bucket=week')
            ->assertOk()
            ->assertJsonPath('data.from', '2026-01-05')
            ->assertJsonPath('data.to', '2026-01-18')
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.series', [
                ['bucket' => '2026-01-05', 'total' => 2],
                ['bucket' => '2026-01-12', 'total' => 0],
            ]);

        $this->getJson('/admin/leads/trend?from=2026-01-10&to=2026-01-12&bucket=month')
            ->assertOk()
            ->assertJsonPath('data.from', '2026-01-01')
            ->assertJsonPath('data.to', '2026-01-31')
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.series', [
                ['bucket' => '2026-01-01', 'total' => 2],
            ]);

        $this->getJson('/admin/leads/trend?from=2026-01-12&to=2026-01-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to']);

        $this->getJson('/admin/leads/trend?bucket=year')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['bucket']);

        $this->actingAs($this->makeAdminWithRoles(), 'admin-api');
        $this->getJson('/admin/leads/trend')->assertForbidden();
    }

    public function test_pre_invoice_trend_is_type_gated_and_scoped(): void
    {
        $first = $this->makeInvoice($this->makeLead(), 'pre_invoice');
        $second = $this->makeInvoice($this->makeLead(), 'pre_invoice');

        Invoice::whereKey($first->id)->update(['created_at' => CarbonImmutable::parse('2026-02-01 09:00:00', 'UTC')]);
        Invoice::whereKey($second->id)->update(['created_at' => CarbonImmutable::parse('2026-02-03 09:00:00', 'UTC')]);

        $this->actingAs($this->makeAdminWithRoles([], ['sales.pre-invoices.view']), 'admin-api');

        $this->getJson('/admin/pre-invoices/trend?type=pre_invoice&from=2026-02-01&to=2026-02-03&bucket=day')
            ->assertOk()
            ->assertJsonPath('data.type', 'pre_invoice')
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.series', [
                ['bucket' => '2026-02-01', 'total' => 1],
                ['bucket' => '2026-02-02', 'total' => 0],
                ['bucket' => '2026-02-03', 'total' => 1],
            ]);

        $this->getJson('/admin/pre-invoices/trend?type=invoice&from=2026-02-01&to=2026-02-03')
            ->assertForbidden();
    }

    public function test_production_batch_trend_is_permission_gated(): void
    {
        $this->actingAs($this->makeAdminWithRoles([], ['production.batches.view']), 'admin-api');

        $this->getJson('/admin/production-batches/trend?from=2026-03-01&to=2026-03-02&bucket=day')
            ->assertOk()
            ->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.series', [
                ['bucket' => '2026-03-01', 'total' => 0],
                ['bucket' => '2026-03-02', 'total' => 0],
            ]);

        $this->actingAs($this->makeAdminWithRoles(), 'admin-api');
        $this->getJson('/admin/production-batches/trend')->assertForbidden();
    }
}
