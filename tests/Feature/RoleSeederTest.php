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
        $crmManagerPermissions = $crmManager->permissions->pluck('name');
        $this->assertTrue($crmManagerPermissions->contains('crm.settings.view'));
        $this->assertTrue($crmManagerPermissions->contains('crm.settings.manage'));
        $this->assertTrue($crmManagerPermissions->contains('crm.happy-calls.view'));
        $this->assertTrue($crmManagerPermissions->contains('crm.happy-calls.manage'));
        $this->assertTrue($crmManagerPermissions->contains('crm.leads.cartable.manage.own'));
        $this->assertTrue($crmManagerPermissions->contains('crm.leads.pools.view'));
        $this->assertTrue($crmManagerPermissions->contains('crm.leads.pools.manage'));
        $this->assertFalse($crmManagerPermissions->contains('crm.leads.cartable.view'));
        $this->assertFalse($crmManagerPermissions->contains('crm.leads.cartable.manage'));
        $this->assertFalse($crmManagerPermissions->contains('marketing.leads.pools.view'));
        $this->assertSame(['crm', 'sales', 'products'], $crmManager->modules);

        $marketingTeamLead = Role::where('name', 'marketing-team-lead')->firstOrFail();
        $marketingTeamLeadPermissions = $marketingTeamLead->permissions->pluck('name');
        $this->assertTrue($marketingTeamLeadPermissions->contains('marketing.leads.death-pool.view'));
        $this->assertTrue($marketingTeamLeadPermissions->contains('marketing.leads.death-pool.manage'));

        $marketingManager = Role::where('name', 'marketing-manager')->firstOrFail();
        $marketingManagerPermissions = $marketingManager->permissions->pluck('name');
        $this->assertFalse($marketingManagerPermissions->contains('marketing.leads.death-pool.manage'));
        $this->assertFalse($marketingManagerPermissions->contains('marketing.leads.death-pool.view'));

        $crmSpecialist = Role::where('name', 'crm-specialist')->firstOrFail();
        $crmSpecialistPermissions = $crmSpecialist->permissions->pluck('name');
        $this->assertFalse($crmSpecialistPermissions->contains('crm.settings.view'));
        $this->assertFalse($crmSpecialistPermissions->contains('crm.settings.manage'));
        $this->assertTrue($crmSpecialistPermissions->contains('crm.leads.cartable.manage.own'));
        $this->assertFalse($crmSpecialistPermissions->contains('crm.leads.cartable.view'));
        $this->assertFalse($crmSpecialistPermissions->contains('crm.leads.cartable.manage'));
        $this->assertTrue($crmSpecialistPermissions->contains('crm.happy-calls.view'));
        $this->assertTrue($crmSpecialistPermissions->contains('crm.happy-calls.evaluate'));
        $this->assertFalse($crmSpecialistPermissions->contains('crm.happy-calls.manage'));
        $this->assertFalse($crmSpecialistPermissions->contains('marketing.leads.pools.view'));
        $this->assertTrue($crmSpecialistPermissions->contains('crm.customers.view'));
        $this->assertTrue($crmSpecialistPermissions->contains('crm.customers.request-lead'));
        $this->assertFalse($crmSpecialistPermissions->contains('crm.customers.manage'));

        $leadEvaluator = Role::where('name', 'lead-evaluator')->firstOrFail();
        $leadEvaluatorPermissions = $leadEvaluator->permissions->pluck('name');
        $this->assertTrue($leadEvaluatorPermissions->contains('marketing.input-requests.manage'));
        $this->assertFalse($leadEvaluatorPermissions->contains('crm.leads.view'));
        $this->assertFalse($leadEvaluatorPermissions->contains('crm.leads.manage'));

        $warehouseManager = Role::where('name', 'warehouse-manager')->firstOrFail();
        $this->assertTrue($warehouseManager->permissions->pluck('name')->contains('warehouses.stock.adjust'));

        $warehouseSpecialist = Role::where('name', 'warehouse-specialist')->firstOrFail();
        $this->assertTrue($warehouseSpecialist->permissions->pluck('name')->contains('warehouses.view'));
        $this->assertFalse($warehouseSpecialist->permissions->pluck('name')->contains('warehouses.manage.own'));
        $this->assertFalse($warehouseSpecialist->permissions->pluck('name')->contains('warehouses.stock.adjust'));

        $productionSpecialist = Role::where('name', 'production-specialist')->firstOrFail();
        $this->assertTrue($productionSpecialist->permissions->pluck('name')->contains('production.slots.view'));

        $operationsManager = Role::where('name', 'operations-manager')->firstOrFail();
        $this->assertTrue($operationsManager->permissions->pluck('name')->contains('production.batches.view'));
        $this->assertTrue($operationsManager->permissions->pluck('name')->contains('production.operations.view'));
        $this->assertTrue($operationsManager->permissions->pluck('name')->contains('production.operations.manage'));

        $productionManager = Role::where('name', 'production-manager')->firstOrFail();
        $this->assertTrue($productionManager->permissions->pluck('name')->contains('production.operations.manage'));

        $qcSpecialist = Role::where('name', 'qc-specialist')->firstOrFail();
        $this->assertTrue($qcSpecialist->permissions->pluck('name')->contains('production.finalized-batches.manage'));
        $this->assertFalse($qcSpecialist->permissions->pluck('name')->contains('production.batches.manage'));
        $this->assertFalse($qcSpecialist->permissions->pluck('name')->contains('production.slots.view'));

        $deliverySpecialist = Role::where('name', 'delivery-specialist')->firstOrFail();
        $this->assertSame(['production'], $deliverySpecialist->modules);
        $this->assertTrue($deliverySpecialist->permissions->pluck('name')->contains('production.finalized-batches.view'));
        $this->assertFalse($deliverySpecialist->permissions->pluck('name')->contains('crm.customers.view'));
        $this->assertFalse($deliverySpecialist->permissions->pluck('name')->contains('production.finalized-batches.manage'));

        $printSpecialist = Role::where('name', 'print-specialist')->firstOrFail();
        $this->assertTrue($printSpecialist->permissions->pluck('name')->contains('supply.printed-officer'));

        $supplyManager = Role::where('name', 'supply-manager')->firstOrFail();
        $this->assertTrue($supplyManager->permissions->pluck('name')->contains('supply.manager'));

        $supplySpecialist = Role::where('name', 'supply-specialist')->firstOrFail();
        $this->assertTrue($supplySpecialist->permissions->pluck('name')->contains('supply.officer'));

        $treasurySpecialist = Role::where('name', 'treasury-specialist')->firstOrFail();
        $this->assertTrue($treasurySpecialist->permissions->pluck('name')->contains('finance.supply-order-payment-orders.pay'));
        $this->assertFalse($treasurySpecialist->permissions->pluck('name')->contains('finance.supply-order-payment-orders.manage'));

        $productManager = Role::where('name', 'product-manager')->firstOrFail();
        $this->assertSame('مدیر محصول', $productManager->label);
        $this->assertTrue($productManager->permissions->pluck('name')->contains('supply.printed-manager'));
        $this->assertFalse($productManager->permissions->pluck('name')->contains('supply.printed-officer'));

        $productSpecialist = Role::where('name', 'product-specialist')->firstOrFail();
        $this->assertSame('کارشناس محصول', $productSpecialist->label);
        $this->assertTrue($productSpecialist->permissions->pluck('name')->contains('supply.printed-officer'));

        foreach (Role::where('guard_name', 'admin-api')->get() as $role) {
            $this->assertTrue(
                $role->permissions->pluck('name')->contains('sales.shop.view'),
                "Role {$role->name} is missing sales.shop.view",
            );
        }
    }
}
