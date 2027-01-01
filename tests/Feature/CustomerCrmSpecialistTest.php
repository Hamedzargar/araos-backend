<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\CustomerUnitCrmSpecialist;
use App\Models\CustomerUnitNegotiator;
use App\Models\InputSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerCrmSpecialistTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(string $email, array $permissions = [], ?string $role = null): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);

        if ($role !== null) {
            $roleModel = Role::firstOrCreate([
                'name' => $role,
                'guard_name' => 'admin-api',
            ]);
            $admin->assignRole($roleModel);
        }

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin-api']);
            $admin->givePermissionTo($permission);
        }

        return $admin;
    }

    protected function makeCustomerWithUnit(string $unit = 'marketing'): Customer
    {
        $customer = Customer::create([
            'legal_name' => 'Customer '.Str::random(5),
            'trade_name' => 'Trade '.Str::random(5),
        ]);

        $user = User::create([
            'first_name' => 'Contact',
            'last_name' => 'Person',
            'phone_number' => '09'.random_int(100000000, 999999999),
            'email' => 'contact'.Str::random(5).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $customer->customerUsers()->create([
            'user_id' => $user->id,
            'organizational_unit' => $unit,
            'is_default' => true,
        ]);

        return $customer;
    }

    public function test_crm_specialist_can_be_bound_and_unbound_per_customer_unit(): void
    {
        $manager = $this->makeAdmin('crm-manager@example.com', ['crm.customers.manage']);
        $specialist = $this->makeAdmin('crm-specialist@example.com', ['crm.leads.cartable.view'], 'crm-specialist');
        $otherSpecialist = $this->makeAdmin('crm-specialist-2@example.com', ['crm.leads.cartable.manage'], 'crm-specialist');
        $customer = $this->makeCustomerWithUnit('marketing');

        $this->actingAs($manager, 'admin-api');

        $this->putJson("/admin/customers/{$customer->id}/crm-specialists", [
            'organization_unit' => 'marketing',
            'admin_id' => $specialist->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.0.organization_unit', 'marketing')
            ->assertJsonPath('data.0.admin_id', $specialist->id)
            ->assertJsonPath('data.0.admin.full_name', 'Test Admin');

        $this->assertDatabaseHas('customer_unit_crm_specialists', [
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
            'admin_id' => $specialist->id,
            'assigned_by' => $manager->id,
        ]);

        $this->getJson("/admin/customers/{$customer->id}/crm-specialists")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.admin_id', $specialist->id);

        $this->putJson("/admin/customers/{$customer->id}/crm-specialists", [
            'organization_unit' => 'marketing',
            'admin_id' => $otherSpecialist->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.0.admin_id', $otherSpecialist->id);

        $this->assertSame(1, CustomerUnitCrmSpecialist::where('customer_id', $customer->id)->count());

        $this->putJson("/admin/customers/{$customer->id}/crm-specialists", [
            'organization_unit' => 'marketing',
            'admin_id' => null,
        ])
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->assertDatabaseMissing('customer_unit_crm_specialists', [
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
        ]);
    }

    public function test_non_crm_admin_cannot_be_bound(): void
    {
        $manager = $this->makeAdmin('crm-manager@example.com', ['crm.customers.manage']);
        $nonCrm = $this->makeAdmin('marketing@example.com', ['marketing.leads.prospector']);
        $customer = $this->makeCustomerWithUnit('marketing');

        $this->actingAs($manager, 'admin-api');

        $this->putJson("/admin/customers/{$customer->id}/crm-specialists", [
            'organization_unit' => 'marketing',
            'admin_id' => $nonCrm->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('admin_id');
    }

    public function test_cartable_admin_without_crm_specialist_role_cannot_be_bound(): void
    {
        $manager = $this->makeAdmin('crm-manager@example.com', ['crm.customers.manage'], 'crm-manager');
        $cartableAdmin = $this->makeAdmin('cartable@example.com', [
            'crm.leads.cartable.view',
            'crm.leads.cartable.manage',
        ], 'crm-manager');
        $customer = $this->makeCustomerWithUnit('marketing');

        $this->actingAs($manager, 'admin-api');

        $this->putJson("/admin/customers/{$customer->id}/crm-specialists", [
            'organization_unit' => 'marketing',
            'admin_id' => $cartableAdmin->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('admin_id');
    }

    public function test_unit_must_belong_to_the_customer(): void
    {
        $manager = $this->makeAdmin('crm-manager@example.com', ['crm.customers.manage']);
        $specialist = $this->makeAdmin('crm-specialist@example.com', ['crm.leads.cartable.view'], 'crm-specialist');
        $customer = $this->makeCustomerWithUnit('marketing');

        $this->actingAs($manager, 'admin-api');

        $this->putJson("/admin/customers/{$customer->id}/crm-specialists", [
            'organization_unit' => 'finance',
            'admin_id' => $specialist->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('organization_unit');
    }

    public function test_crm_specialist_binding_permissions(): void
    {
        $viewer = $this->makeAdmin('crm-viewer@example.com', ['crm.customers.view']);
        $specialist = $this->makeAdmin('crm-specialist@example.com', ['crm.leads.cartable.view'], 'crm-specialist');
        $customer = $this->makeCustomerWithUnit('marketing');

        $this->actingAs($viewer, 'admin-api');

        $this->getJson("/admin/customers/{$customer->id}/crm-specialists")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->putJson("/admin/customers/{$customer->id}/crm-specialists", [
            'organization_unit' => 'marketing',
            'admin_id' => $specialist->id,
        ])->assertForbidden();

        $outsider = $this->makeAdmin('outsider@example.com', []);
        $this->actingAs($outsider, 'admin-api');

        $this->getJson("/admin/customers/{$customer->id}/crm-specialists")
            ->assertForbidden();
    }

    public function test_crm_specialist_picker_lists_only_crm_specialist_role_admins(): void
    {
        $actor = $this->makeAdmin('actor@example.com', ['crm.customers.manage']);
        $specialist = $this->makeAdmin('crm-specialist@example.com', ['crm.leads.cartable.view'], 'crm-specialist');
        $manager = $this->makeAdmin('crm-manager@example.com', ['crm.leads.cartable.manage'], 'crm-specialist');
        $ownSpecialist = $this->makeAdmin('crm-own@example.com', ['crm.leads.cartable.manage.own'], 'crm-specialist');
        $marketing = $this->makeAdmin('marketing@example.com', ['marketing.leads.prospector']);
        $inactive = $this->makeAdmin('inactive@example.com', ['crm.leads.cartable.view'], 'crm-specialist');
        $inactive->update(['is_active' => false]);

        $this->actingAs($actor, 'admin-api');

        $response = $this->getJson('/admin/admins/picker?crm_role=specialist&per_page=100')
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($specialist->id, $ids);
        $this->assertContains($manager->id, $ids);
        $this->assertContains($ownSpecialist->id, $ids);
        $this->assertNotContains($marketing->id, $ids);
        $this->assertNotContains($inactive->id, $ids);
    }

    public function test_crm_specialist_only_sees_assigned_customers(): void
    {
        $manager = $this->makeAdmin('crm-manager@example.com', ['crm.customers.manage'], 'crm-manager');
        $specialist = $this->makeAdmin('crm-specialist@example.com', [
            'crm.customers.view',
            'crm.customers.request-lead',
            'crm.leads.cartable.manage.own',
        ], 'crm-specialist');

        $customerA = $this->makeCustomerWithUnit('marketing');
        $customerB = $this->makeCustomerWithUnit('marketing');

        CustomerUnitCrmSpecialist::create([
            'customer_id' => $customerA->id,
            'organization_unit' => 'marketing',
            'admin_id' => $specialist->id,
            'assigned_at' => now(),
        ]);

        $this->actingAs($specialist, 'admin-api');

        $response = $this->getJson('/admin/customers?per_page=100')->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertContains($customerA->id, $ids);
        $this->assertNotContains($customerB->id, $ids);
        $response->assertJsonPath('data.0.crm_assigned_units.0.organization_unit', 'marketing');

        $this->getJson("/admin/customers/{$customerA->id}")->assertOk();
        $this->getJson("/admin/customers/{$customerB->id}")->assertForbidden();

        $this->actingAs($manager, 'admin-api');
        $managerIds = collect($this->getJson('/admin/customers?per_page=100')->assertOk()->json('data'))
            ->pluck('id')->all();
        $this->assertContains($customerA->id, $managerIds);
        $this->assertContains($customerB->id, $managerIds);
    }

    public function test_crm_specialist_can_request_lead_only_for_assigned_unit_with_negotiator(): void
    {
        $specialist = $this->makeAdmin('crm-specialist@example.com', [
            'crm.customers.view',
            'crm.customers.request-lead',
            'crm.leads.cartable.manage.own',
            'crm.happy-calls.view',
            'crm.happy-calls.evaluate',
        ], 'crm-specialist');
        $negotiator = $this->makeAdmin('negotiator@example.com', ['sales.leads.negotiate'], 'sales-specialist');
        $source = InputSource::firstOrCreate(['name' => 'Source marketing'], ['is_active' => true]);

        $customer = $this->makeCustomerWithUnit('marketing');
        $secondUser = User::create([
            'first_name' => 'Sales',
            'last_name' => 'Contact',
            'phone_number' => '09'.random_int(100000000, 999999999),
            'email' => 'sales'.Str::random(5).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $customer->customerUsers()->create([
            'user_id' => $secondUser->id,
            'organizational_unit' => 'sales',
            'is_default' => false,
        ]);

        CustomerUnitCrmSpecialist::create([
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
            'admin_id' => $specialist->id,
            'assigned_at' => now(),
        ]);

        foreach (['marketing', 'sales'] as $unit) {
            CustomerUnitNegotiator::create([
                'customer_id' => $customer->id,
                'organization_unit' => $unit,
                'admin_id' => $negotiator->id,
                'assigned_at' => now(),
            ]);
        }

        $this->actingAs($specialist, 'admin-api');

        $units = $this->getJson("/admin/customers/{$customer->id}/units-with-negotiator")
            ->assertOk()
            ->json('data');
        $this->assertCount(1, $units);
        $this->assertSame('marketing', $units[0]['organization_unit']);

        $leadId = $this->postJson("/admin/customers/{$customer->id}/leads", [
            'organizational_unit' => 'marketing',
            'full_name' => 'New Contact',
            'phone' => '09120000021',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.stage', 'lead')
            ->assertJsonPath('data.crm_specialist_id', $specialist->id)
            ->json('data.id');

        $this->postJson("/admin/customers/{$customer->id}/leads", [
            'organizational_unit' => 'sales',
            'full_name' => 'Other Unit Contact',
            'phone' => '09120000022',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('organizational_unit');

        $this->getJson('/admin/crm/leads/stats')
            ->assertOk()
            ->assertJsonPath('data.pending_evaluation', 1)
            ->assertJsonPath('data.total', 1);

        $cartableIds = collect($this->getJson('/admin/crm/leads/my?stage=lead&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id')->all();
        $this->assertContains($leadId, $cartableIds);

        $this->getJson("/admin/leads/{$leadId}")
            ->assertOk()
            ->assertJsonPath('data.can_manage', false);
    }

    public function test_crm_specialist_cold_pool_is_only_in_leads_control_center_and_read_only(): void
    {
        $specialist = $this->makeAdmin('crm-specialist@example.com', [
            'crm.customers.view',
            'crm.leads.cartable.manage.own',
        ], 'crm-specialist');

        $customer = $this->makeCustomerWithUnit('marketing');
        $otherCustomer = $this->makeCustomerWithUnit('marketing');
        $contact = $customer->customerUsers()->firstOrFail();
        $otherContact = $otherCustomer->customerUsers()->firstOrFail();

        CustomerUnitCrmSpecialist::create([
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
            'admin_id' => $specialist->id,
            'assigned_at' => now(),
        ]);

        $coldLead = $customer->leads()->create([
            'customer_user_id' => $contact->id,
            'stage' => 'cold_pool',
            'entered_stage_at' => now(),
        ]);
        $otherColdLead = $otherCustomer->leads()->create([
            'customer_user_id' => $otherContact->id,
            'stage' => 'cold_pool',
            'entered_stage_at' => now(),
        ]);

        $this->actingAs($specialist, 'admin-api');

        // Cold pool is no longer part of the CRM cartable.
        $this->getJson('/admin/crm/leads/stats')
            ->assertOk()
            ->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.pending_evaluation', 0)
            ->assertJsonPath('data.funnel_2_1', 0)
            ->assertJsonPath('data.funnel_2_2', 0)
            ->assertJsonMissingPath('data.cold_pool');

        $cartableIds = collect($this->getJson('/admin/crm/leads/my?per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id')->all();
        $this->assertNotContains($coldLead->id, $cartableIds);

        // The leads control center shows only the specialist's own cold-pool lead.
        $this->getJson('/admin/leads/stats')
            ->assertOk()
            ->assertJsonPath('data.cold_pool', 1)
            ->assertJsonPath('data.total', 1);

        $controlIds = collect($this->getJson('/admin/leads?stage=cold_pool&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id')->all();
        $this->assertContains($coldLead->id, $controlIds);
        $this->assertNotContains($otherColdLead->id, $controlIds);

        $this->getJson("/admin/leads/{$coldLead->id}")
            ->assertOk()
            ->assertJsonPath('data.can_manage', false);
        $this->getJson("/admin/leads/{$otherColdLead->id}")->assertForbidden();

        $this->putJson("/admin/leads/{$coldLead->id}", [
            'full_name' => 'Edited Cold Lead',
        ])->assertForbidden();

        $this->postJson("/admin/leads/{$coldLead->id}/send-to-death-pool")
            ->assertForbidden();
    }
}
