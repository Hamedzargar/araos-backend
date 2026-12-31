<?php

namespace Tests\Feature;

use App\Actions\Inquiry\UpdateSupplierInquiryPreferenceAction;
use App\Actions\Supplier\CreateSupplierAction;
use App\Models\Admin;
use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Notifications\SupplierCreatedNotification;
use App\Notifications\SupplierOptInNotification;
use App\Notifications\SupplierOptOutNotification;
use App\Notifications\UserLoggedInNotification;
use App\Support\NotificationSettings;
use Database\Seeders\NotificationSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class NotificationSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(?string $email = null): Admin
    {
        return Admin::create([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => $email ?? 'admin'.Str::random(6).'@example.com',
            'password' => bcrypt('password'),
        ]);
    }

    protected function makeSuperAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);
        $admin = $this->makeAdmin('super@example.com');
        $admin->assignRole($role);

        return $admin;
    }

    protected function makeRole(string $name, ?string $label = null): Role
    {
        return Role::firstOrCreate(
            ['name' => $name, 'guard_name' => 'admin-api', 'team_id' => null],
            ['label' => $label ?? $name],
        );
    }

    protected function makePermission(string $name): Permission
    {
        return Permission::firstOrCreate([
            'name' => $name,
            'guard_name' => 'admin-api',
        ]);
    }

    public function test_index_returns_catalog_and_roles(): void
    {
        $this->makeRole('sales-manager', 'مدیر فروش');
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $response = $this->getJson('/admin/notification-settings')->assertOk();

        $response->assertJsonStructure([
            'data' => [
                'notifications' => [
                    ['key', 'label', 'type', 'enabled', 'roles', 'default_enabled', 'default_roles'],
                ],
                'roles' => [
                    ['name', 'label'],
                ],
            ],
        ]);

        $keys = collect($response->json('data.notifications'))->pluck('key');

        $this->assertCount(148, $keys);
        $this->assertContains('lead_evaluated', $keys);
        $this->assertContains('lead_discrepancy_registered', $keys);
        $this->assertContains('lead_discrepancy_reviewed', $keys);
        $this->assertContains('user_logged_in', $keys);
        $this->assertContains('supplier_opt_in', $keys);

        $leadEvaluated = collect($response->json('data.notifications'))->firstWhere('key', 'lead_evaluated');
        $this->assertTrue($leadEvaluated['enabled']);
        $this->assertTrue($leadEvaluated['default_enabled']);
    }

    public function test_index_requires_notifications_view_permission(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        $this->getJson('/admin/notification-settings')->assertForbidden();

        $admin->givePermissionTo($this->makePermission('notifications.view'));

        $this->getJson('/admin/notification-settings')->assertOk();
    }

    public function test_update_requires_notifications_manage_permission(): void
    {
        $admin = $this->makeAdmin();
        $admin->givePermissionTo($this->makePermission('notifications.view'));
        $this->actingAs($admin, 'admin-api');

        $this->putJson('/admin/notification-settings/user_logged_in', ['enabled' => false])
            ->assertForbidden();

        $admin->givePermissionTo($this->makePermission('notifications.manage'));

        $this->putJson('/admin/notification-settings/user_logged_in', ['enabled' => false])
            ->assertOk();
    }

    public function test_update_sets_enabled_and_roles(): void
    {
        $this->makeRole('sales-manager', 'مدیر فروش');
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->putJson('/admin/notification-settings/product_updated', [
            'enabled' => false,
            'roles' => ['sales-manager'],
        ])
            ->assertOk()
            ->assertJsonPath('data.key', 'product_updated')
            ->assertJsonPath('data.enabled', false)
            ->assertJsonPath('data.roles', ['sales-manager']);

        $this->assertDatabaseHas('notification_settings', [
            'key' => 'product_updated',
            'enabled' => false,
        ]);
    }

    public function test_update_roles_null_means_all_users(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->putJson('/admin/notification-settings/supplier_opt_in', [
            'enabled' => true,
            'roles' => null,
        ])
            ->assertOk()
            ->assertJsonPath('data.roles', null)
            ->assertJsonPath('data.enabled', true);
    }

    public function test_update_rejects_unknown_role(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->putJson('/admin/notification-settings/product_updated', [
            'roles' => ['does-not-exist'],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['roles.0']);
    }

    public function test_update_unknown_key_returns_not_found(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->putJson('/admin/notification-settings/unknown_key', ['enabled' => false])
            ->assertNotFound();
    }

    public function test_disabled_notification_is_not_stored(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->putJson('/admin/notification-settings/user_logged_in', ['enabled' => false])
            ->assertOk();

        $admin->notify(new UserLoggedInNotification($admin));

        $this->assertSame(0, $admin->notifications()->count());
    }

    public function test_seeder_mirrors_server_overrides(): void
    {
        $this->seed(NotificationSettingSeeder::class);

        $this->assertDatabaseCount('notification_settings', 108);
        $this->assertDatabaseHas('notification_settings', [
            'key' => 'user_logged_in',
            'enabled' => true,
        ]);
        $this->assertDatabaseHas('notification_settings', [
            'key' => 'lead_discrepancy_registered',
            'enabled' => true,
        ]);
        $this->assertDatabaseHas('notification_settings', [
            'key' => 'lead_discrepancy_reviewed',
            'enabled' => true,
        ]);
        $this->assertDatabaseHas('notification_settings', [
            'key' => 'account_deactivated',
            'enabled' => false,
        ]);

        $settings = app(NotificationSettings::class);

        $this->assertTrue($settings->get('user_logged_in')['enabled']);
        $this->assertNull($settings->get('user_logged_in')['roles']);
        $this->assertSame(['print-specialist', 'supply-specialist'], $settings->get('supplier_opt_in')['roles']);
        $this->assertFalse($settings->get('account_deactivated')['enabled']);
        // Keys without an override still fall back to the catalog default (off).
        $this->assertFalse($settings->get('role_assigned')['enabled']);
    }

    public function test_notifications_are_disabled_by_default(): void
    {
        $admin = $this->makeAdmin();

        $admin->notify(new UserLoggedInNotification($admin));

        $this->assertSame(0, $admin->notifications()->count());
    }

    public function test_role_restricted_notification_only_reaches_matching_roles(): void
    {
        $role = $this->makeRole('sales-manager', 'مدیر فروش');
        $withRole = $this->makeAdmin('with-role@example.com');
        $withRole->assignRole($role);
        $withoutRole = $this->makeAdmin('without-role@example.com');

        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->putJson('/admin/notification-settings/user_logged_in', [
            'enabled' => true,
            'roles' => ['sales-manager'],
        ])->assertOk();

        $withRole->notify(new UserLoggedInNotification($withRole));
        $withoutRole->notify(new UserLoggedInNotification($withoutRole));

        $this->assertSame(1, $withRole->notifications()->count());
        $this->assertSame(0, $withoutRole->notifications()->count());
    }

    public function test_all_users_setting_delivers_to_any_admin(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->putJson('/admin/notification-settings/user_logged_in', [
            'enabled' => true,
            'roles' => null,
        ])
            ->assertOk();

        $admin->notify(new UserLoggedInNotification($admin));

        $this->assertSame(1, $admin->notifications()->count());
    }

    public function test_empty_roles_array_delivers_to_nobody(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->putJson('/admin/notification-settings/user_logged_in', [
            'enabled' => true,
            'roles' => [],
        ])
            ->assertOk();

        $admin->notify(new UserLoggedInNotification($admin));

        $this->assertSame(0, $admin->notifications()->count());
    }

    public function test_supplier_opt_in_notifies_other_super_admins_only(): void
    {
        $actor = $this->makeSuperAdmin();
        $otherSuperAdmin = $this->makeAdmin('other-super@example.com');
        $otherSuperAdmin->assignRole(Role::where('name', 'super-admin')->firstOrFail());
        $regular = $this->makeAdmin('regular@example.com');

        $this->actingAs($actor, 'admin-api');

        $product = Product::create(['name' => 'P', 'slug' => 'p-'.Str::random(4)]);
        $supplier = Supplier::create([
            'name' => 'S',
            'status' => 'approved',
            'is_active' => true,
            'is_profile_completed' => true,
        ]);

        $otherSuperAdmin->notifications()->delete();
        $regular->notifications()->delete();

        app(NotificationSettings::class)->update('supplier_opt_in', true);

        (new UpdateSupplierInquiryPreferenceAction)->execute($product, $supplier, true);

        $this->assertSame(0, $actor->notifications()->count());
        $this->assertSame(1, $otherSuperAdmin->notifications()->count());
        $this->assertSame(0, $regular->notifications()->count());

        $notification = $otherSuperAdmin->notifications()->firstOrFail();

        $this->assertSame(SupplierOptInNotification::class, $notification->type);
        $this->assertSame("/products/{$product->id}", $notification->data['action_url']);
        $this->assertArrayHasKey('body', $notification->data);
        $this->assertArrayHasKey('severity', $notification->data);
        $this->assertArrayHasKey('context', $notification->data);
    }

    public function test_supplier_opt_out_uses_standard_payload(): void
    {
        $actor = $this->makeSuperAdmin();
        $otherSuperAdmin = $this->makeAdmin('other-super@example.com');
        $otherSuperAdmin->assignRole(Role::where('name', 'super-admin')->firstOrFail());

        $this->actingAs($actor, 'admin-api');

        $product = Product::create(['name' => 'P', 'slug' => 'p-'.Str::random(4)]);
        $supplier = Supplier::create([
            'name' => 'S',
            'status' => 'approved',
            'is_active' => true,
            'is_profile_completed' => true,
        ]);

        $otherSuperAdmin->notifications()->delete();

        app(NotificationSettings::class)->update('supplier_opt_out', true);

        (new UpdateSupplierInquiryPreferenceAction)->execute($product, $supplier, false);

        $notification = $otherSuperAdmin->notifications()->firstOrFail();

        $this->assertSame(SupplierOptOutNotification::class, $notification->type);
        $this->assertSame("/products/{$product->id}", $notification->data['action_url']);
        $this->assertSame('warning', $notification->data['severity']);
    }

    public function test_supplier_created_does_not_notify_actor(): void
    {
        app(NotificationSettings::class)->update('supplier_created', true);

        $actor = $this->makeSuperAdmin();
        $this->actingAs($actor, 'admin-api');

        (new CreateSupplierAction)->execute([
            'legal_name' => 'Test Supplier',
            'assigned_admin_id' => $actor->id,
        ]);

        $this->assertSame(0, $actor->notifications()->count());
    }

    public function test_supplier_created_notifies_another_assigned_admin(): void
    {
        app(NotificationSettings::class)->update('supplier_created', true);

        $actor = $this->makeSuperAdmin();
        $assigned = $this->makeAdmin('assigned@example.com');
        $this->actingAs($actor, 'admin-api');

        (new CreateSupplierAction)->execute([
            'legal_name' => 'Test Supplier',
            'assigned_admin_id' => $assigned->id,
        ]);

        $this->assertSame(1, $assigned->notifications()->count());
        $this->assertSame(SupplierCreatedNotification::class, $assigned->notifications()->firstOrFail()->type);
    }
}
