<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Department;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminDepartmentScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function makeDepartment(string $slug): Department
    {
        return Department::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
        ]);
    }

    /**
     * @param  array<int, Department>  $departments
     * @param  array<int, string>  $permissions
     */
    protected function makeAdmin(array $departments = [], array $permissions = []): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Actor',
            'last_name' => Str::random(4),
            'email' => 'actor'.Str::random(6).'@example.com',
            'password' => bcrypt('password'),
        ]);

        if ($departments !== []) {
            $admin->departments()->attach(collect($departments)->pluck('id')->all());
        }

        foreach ($permissions as $permission) {
            $admin->givePermissionTo(Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'admin-api',
            ]));
        }

        return $admin;
    }

    public function test_warehouse_user_must_share_a_department_with_the_actor(): void
    {
        $supply = $this->makeDepartment('supply');
        $warehouse = $this->makeDepartment('warehouse');

        $actor = $this->makeAdmin([$supply], ['production.warehouses.manage']);
        $sameDepartment = $this->makeAdmin([$supply]);
        $otherDepartment = $this->makeAdmin([$warehouse]);

        $this->actingAs($actor, 'admin-api');

        $warehouseModel = Warehouse::create(['name' => 'Main', 'is_main' => true]);

        $this->postJson("/admin/warehouses/{$warehouseModel->id}/users", ['admin_id' => $sameDepartment->id])
            ->assertOk();

        $this->postJson("/admin/warehouses/{$warehouseModel->id}/users", ['admin_id' => $otherDepartment->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('admin_id');
    }

    public function test_supplier_assigned_admin_must_match_printed_permission(): void
    {
        $actor = $this->makeAdmin([], ['supply.manager']);
        $printedOfficer = $this->makeAdmin([], ['supply.printed-officer']);
        $normalOfficer = $this->makeAdmin([], ['supply.officer']);
        $superAdmin = $this->makeAdmin([], []);
        $superAdmin->assignRole(Role::firstOrCreate([
            'name' => 'super-admin',
            'guard_name' => 'admin-api',
        ]));

        $this->actingAs($actor, 'admin-api');

        $payload = [
            'nature' => 'legal',
            'legal_name' => 'Test Supplier',
            'contact_name' => 'Contact',
            'head_office_address' => 'Address',
            'contact_mobile' => '09120000000',
        ];

        $this->postJson('/admin/suppliers', $payload + [
            'is_printed_only' => true,
            'assigned_admin_id' => $printedOfficer->id,
        ])->assertCreated();

        $this->postJson('/admin/suppliers', $payload + [
            'legal_name' => 'Wrong Printed Supplier',
            'is_printed_only' => true,
            'assigned_admin_id' => $normalOfficer->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('assigned_admin_id');

        $this->postJson('/admin/suppliers', $payload + [
            'legal_name' => 'Normal Supplier',
            'is_printed_only' => false,
            'assigned_admin_id' => $normalOfficer->id,
        ])->assertCreated();

        $this->postJson('/admin/suppliers', $payload + [
            'legal_name' => 'Wrong Normal Supplier',
            'is_printed_only' => false,
            'assigned_admin_id' => $printedOfficer->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('assigned_admin_id');

        $this->postJson('/admin/suppliers', $payload + [
            'legal_name' => 'Super Admin Supplier',
            'is_printed_only' => false,
            'assigned_admin_id' => $superAdmin->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('assigned_admin_id');

        $ids = collect(
            $this->getJson('/admin/admins?supply_permission=officer&per_page=100')
                ->assertOk()
                ->json('data')
        )->pluck('id');

        $this->assertTrue($ids->contains($normalOfficer->id));
        $this->assertFalse($ids->contains($printedOfficer->id));
        $this->assertFalse($ids->contains($superAdmin->id));
    }

    public function test_admin_listing_can_be_filtered_to_the_actors_departments(): void
    {
        $supply = $this->makeDepartment('supply');
        $warehouse = $this->makeDepartment('warehouse');

        $actor = $this->makeAdmin([$supply], ['admins.view']);
        $sameDepartment = $this->makeAdmin([$supply]);
        $otherDepartment = $this->makeAdmin([$warehouse]);

        $this->actingAs($actor, 'admin-api');

        $ids = collect(
            $this->getJson('/admin/admins?same_department=1&per_page=100')
                ->assertOk()
                ->json('data')
        )->pluck('id');

        $this->assertTrue($ids->contains($sameDepartment->id));
        $this->assertFalse($ids->contains($otherDepartment->id));
    }

    public function test_super_admin_bypasses_the_department_filter(): void
    {
        $warehouse = $this->makeDepartment('warehouse');

        $superAdmin = $this->makeAdmin([], ['production.warehouses.manage']);
        $superAdmin->assignRole(Role::firstOrCreate([
            'name' => 'super-admin',
            'guard_name' => 'admin-api',
        ]));

        $otherDepartment = $this->makeAdmin([$warehouse]);

        $this->actingAs($superAdmin, 'admin-api');

        $warehouseModel = Warehouse::create(['name' => 'Main', 'is_main' => true]);

        $this->postJson("/admin/warehouses/{$warehouseModel->id}/users", ['admin_id' => $otherDepartment->id])
            ->assertOk();
    }
}
