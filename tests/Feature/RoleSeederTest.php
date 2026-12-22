<?php

namespace Tests\Feature;

use App\Models\Role;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_seeder_creates_the_final_role_catalog(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->assertSame(27, Role::where('guard_name', 'admin-api')->count());

        $systemManager = Role::where('name', 'system-manager')->firstOrFail();
        $systemPermissions = $systemManager->permissions->pluck('name');
        $this->assertTrue($systemPermissions->contains('admins.roles.view'));
        $this->assertFalse($systemPermissions->contains('admins.roles.assign'));
        $this->assertTrue($systemPermissions->contains('media.delete'));
        $this->assertSame(array_keys(config('permissions')), $systemManager->modules);

        $dataEntry = Role::where('name', 'data-entry-specialist')->firstOrFail();
        $this->assertSame(['products', 'data-entry-requests'], $dataEntry->modules);
        $this->assertTrue($dataEntry->permissions->pluck('name')->contains('data-entry-requests.manage'));

        $crmManager = Role::where('name', 'crm-manager')->firstOrFail();
        $this->assertTrue($crmManager->permissions->pluck('name')->contains('crm.settings.view'));
        $this->assertTrue($crmManager->permissions->pluck('name')->contains('crm.settings.manage'));

        $warehouseManager = Role::where('name', 'warehouse-manager')->firstOrFail();
        $this->assertTrue($warehouseManager->permissions->pluck('name')->contains('warehouses.stock.adjust'));

        $productionSpecialist = Role::where('name', 'production-specialist')->firstOrFail();
        $this->assertTrue($productionSpecialist->permissions->pluck('name')->contains('production.slots.view'));

        $operationsManager = Role::where('name', 'operations-manager')->firstOrFail();
        $this->assertTrue($operationsManager->permissions->pluck('name')->contains('production.batches.view'));

        $printSpecialist = Role::where('name', 'print-specialist')->firstOrFail();
        $this->assertTrue($printSpecialist->permissions->pluck('name')->contains('supply.printed-officer'));
    }
}
