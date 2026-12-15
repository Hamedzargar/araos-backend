<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Department;
use App\Models\Role;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function makeSuperAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'super'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makePermission(string $name): Permission
    {
        return Permission::firstOrCreate([
            'name' => $name,
            'guard_name' => 'admin-api',
        ]);
    }

    public function test_permission_catalog_returns_groups_and_own_variants(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->makePermission('suppliers.view');
        $this->makePermission('suppliers.view.own');

        $this->getJson('/admin/permissions')
            ->assertOk()
            ->assertJsonStructure([
                'groups' => [
                    ['key', 'label', 'permissions' => [['name', 'label']]],
                ],
                'permissions' => [
                    ['id', 'name', 'label'],
                ],
            ])
            ->assertJsonPath('groups.0.key', 'departments');
    }

    public function test_modules_route_returns_dynamic_modules(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->getJson('/admin/modules')
            ->assertOk()
            ->assertJsonStructure([
                'modules' => [
                    ['key', 'label', 'permissions' => [['name', 'label', 'scope']]],
                ],
            ])
            ->assertJsonPath('modules.0.key', 'departments');
    }

    public function test_can_create_a_role_with_modules_and_permissions(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->makePermission('suppliers.view');
        $this->makePermission('suppliers.edit');

        $this->postJson('/admin/roles', [
            'name' => 'supplier-manager',
            'label' => 'مدیر تامین',
            'description' => 'مدیریت تامین‌کنندگان',
            'modules' => ['suppliers'],
            'permissions' => ['suppliers.view', 'suppliers.edit'],
        ])->assertCreated()
            ->assertJsonPath('role.name', 'supplier-manager')
            ->assertJsonPath('role.label', 'مدیر تامین')
            ->assertJsonPath('role.modules', ['suppliers'])
            ->assertJsonCount(2, 'role.permissions');
    }

    public function test_can_update_role_modules_and_permissions(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->makePermission('suppliers.view');
        $this->makePermission('suppliers.edit');

        $role = Role::create([
            'name' => 'supplier-manager',
            'label' => 'مدیر تامین',
            'guard_name' => 'admin-api',
            'team_id' => null,
            'modules' => ['suppliers'],
        ]);
        $role->syncPermissions(['suppliers.view', 'suppliers.edit']);

        $this->putJson("/admin/roles/{$role->id}", [
            'label' => 'مدیر تامین ارشد',
            'modules' => ['suppliers', 'inquiries'],
            'permissions' => ['suppliers.view'],
        ])->assertOk()
            ->assertJsonPath('role.label', 'مدیر تامین ارشد')
            ->assertJsonPath('role.modules', ['suppliers', 'inquiries'])
            ->assertJsonCount(1, 'role.permissions');
    }

    public function test_cannot_delete_a_role_assigned_to_admins(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $role = Role::create([
            'name' => 'supplier-manager',
            'label' => 'مدیر تامین',
            'guard_name' => 'admin-api',
            'team_id' => null,
            'modules' => ['suppliers'],
        ]);

        $admin = Admin::create([
            'first_name' => 'Supplier',
            'last_name' => 'Admin',
            'email' => 'supplier'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $admin->assignRole($role);

        $this->deleteJson("/admin/roles/{$role->id}")->assertStatus(409);
    }

    public function test_auth_me_exposes_modules_permissions_and_departments(): void
    {
        $this->makePermission('suppliers.view');
        $this->makePermission('suppliers.edit');

        $department = Department::create([
            'name' => 'تامین',
            'slug' => 'supply',
            'is_active' => true,
        ]);

        $admin = Admin::create([
            'first_name' => 'Supplier',
            'last_name' => 'Admin',
            'email' => 'supplier'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $role = Role::create([
            'name' => 'supplier-manager',
            'label' => 'مدیر تامین',
            'guard_name' => 'admin-api',
            'team_id' => null,
            'modules' => ['suppliers'],
        ]);
        $role->syncPermissions(['suppliers.view', 'suppliers.edit']);

        $admin->assignRole($role);
        $admin->departments()->sync([$department->id]);

        $this->actingAs($admin, 'admin-api');

        $this->getJson('/admin/auth/me')
            ->assertOk()
            ->assertJsonPath('admin.is_super_admin', false)
            ->assertJsonPath('admin.modules', ['suppliers'])
            ->assertJsonCount(2, 'admin.permissions')
            ->assertJsonFragment(['suppliers.edit'])
            ->assertJsonPath('admin.departments.0.key', 'supply');

        $this->getJson('/admin/auth/permissions')
            ->assertOk()
            ->assertJsonPath('is_super_admin', false)
            ->assertJsonPath('modules', ['suppliers'])
            ->assertJsonCount(2, 'permissions')
            ->assertJsonPath('departments.0.key', 'supply');
    }

    public function test_own_scope_can_update_own_record_only(): void
    {
        $this->makePermission('suppliers.view.own');
        $this->makePermission('suppliers.edit.own');

        $admin = Admin::create([
            'first_name' => 'Own',
            'last_name' => 'Admin',
            'email' => 'own'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $other = Admin::create([
            'first_name' => 'Other',
            'last_name' => 'Admin',
            'email' => 'other'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $role = Role::create([
            'name' => 'supplier-own',
            'label' => 'کارشناس تامین',
            'guard_name' => 'admin-api',
            'team_id' => null,
            'modules' => ['suppliers'],
        ]);
        $role->syncPermissions(['suppliers.view.own', 'suppliers.edit.own']);

        $admin->assignRole($role);

        $own = Supplier::create([
            'name' => 'Own Supplier',
            'status' => 'approved',
            'is_active' => true,
            'is_profile_completed' => true,
            'created_by' => $admin->id,
        ]);

        $otherSupplier = Supplier::create([
            'name' => 'Other Supplier',
            'status' => 'approved',
            'is_active' => true,
            'is_profile_completed' => true,
            'created_by' => $other->id,
        ]);

        $this->actingAs($admin, 'admin-api');

        $this->putJson("/admin/suppliers/{$own->id}", ['name' => 'Own Updated'])->assertOk();
        $this->putJson("/admin/suppliers/{$otherSupplier->id}", ['name' => 'Other Updated'])->assertForbidden();
    }

    public function test_department_detail_lists_roles_and_users(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $department = Department::create([
            'name' => 'تامین',
            'slug' => 'supply',
            'is_active' => true,
        ]);

        $role = Role::create([
            'name' => 'supplier-manager',
            'label' => 'مدیر تامین',
            'guard_name' => 'admin-api',
            'team_id' => null,
            'modules' => ['suppliers'],
        ]);

        $admin = Admin::create([
            'first_name' => 'Supplier',
            'last_name' => 'Admin',
            'email' => 'supplier'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $admin->assignRole($role);
        $admin->departments()->sync([$department->id]);

        $this->getJson("/admin/departments/{$department->id}")
            ->assertOk()
            ->assertJsonPath('data.roles.0.role', 'supplier-manager')
            ->assertJsonPath('data.roles.0.users.0.id', $admin->id);
    }
}
