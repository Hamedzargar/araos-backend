<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\CustomerDelivery;
use App\Models\CustomerUnitCrmSpecialist;
use App\Models\CustomerUnitNegotiator;
use App\Models\InputSource;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\RejectionReason;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EvaluationActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(string $email, array $permissions = [], bool $superAdmin = false, ?string $roleName = null): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);

        if ($superAdmin) {
            $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);
            $admin->assignRole($role);
        }

        if ($roleName !== null) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'admin-api']);
            $admin->assignRole($role);
        }

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin-api']);
            $admin->givePermissionTo($permission);
        }

        return $admin;
    }

    protected function makeEvaluator(): Admin
    {
        return $this->makeAdmin('evaluator@example.com', [
            'marketing.input-requests.view',
            'marketing.input-requests.manage',
        ]);
    }

    protected function makeTeamLead(string $email = 'team-lead@example.com'): Admin
    {
        $admin = $this->makeAdmin($email, []);
        $role = Role::firstOrCreate([
            'name' => 'marketing-team-lead',
            'guard_name' => 'admin-api',
        ]);
        $admin->assignRole($role);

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

    protected function makeLead(Customer $customer, string $unit = 'marketing'): Lead
    {
        $contact = $customer->customerUsers()->where('organizational_unit', $unit)->firstOrFail();
        $source = InputSource::firstOrCreate(['name' => 'Source '.$unit], ['is_active' => true]);

        return Lead::create([
            'customer_id' => $customer->id,
            'customer_user_id' => $contact->id,
            'input_source_id' => $source->id,
            'stage' => 'lead',
        ]);
    }

    protected function attachProspector(Lead $lead, Admin $prospector): void
    {
        $lead->update(['admin_id' => $prospector->id]);

        LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => $lead->customerUser?->organizational_unit ?? 'marketing',
            'admin_id' => $prospector->id,
            'role' => 'prospector',
            'stage' => $lead->stage?->value,
            'assigned_at' => now(),
        ]);
    }

    protected function assignTeamLead(Lead $lead, Admin $teamLead, bool $released = false): void
    {
        LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => $lead->customerUser?->organizational_unit ?? 'marketing',
            'admin_id' => $teamLead->id,
            'role' => 'team_lead',
            'stage' => $lead->stage?->value,
            'assigned_at' => now(),
            'released_at' => $released ? now() : null,
            'released_reason' => $released ? 'reassigned' : null,
        ]);
    }

    protected function makeDeliveredEvaluatedOrder(Customer $customer, string $unit): Invoice
    {
        $lead = $this->makeLead($customer, $unit);
        $lead->update(['stage' => 'funnel_5']);

        $invoice = Invoice::create([
            'lead_id' => $lead->id,
            'pre_invoice_code' => (string) random_int(100000, 999999),
            'customer_id' => $customer->id,
            'status' => 'completed',
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'internal',
            'payment_mode' => 'full',
            'total' => 1000000,
            'qualification_completed_at' => now(),
        ]);

        CustomerDelivery::create([
            'invoice_id' => $invoice->id,
            'receiver_name' => 'Receiver',
            'quantity' => 1,
            'delivered_at' => now(),
        ]);

        return $invoice;
    }

    public function test_reject_can_target_cold_pool_or_death_pool(): void
    {
        $this->actingAs($this->makeEvaluator(), 'admin-api');

        $reason = RejectionReason::create(['context' => 'lead', 'title' => 'دلیل تست', 'is_active' => true]);

        $coldLead = $this->makeLead($this->makeCustomerWithUnit());
        $this->postJson("/admin/input-requests/{$coldLead->id}/reject", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'توضیح',
            'destination' => 'cold_pool',
        ])->assertNoContent();

        $this->assertDatabaseHas('leads', [
            'id' => $coldLead->id,
            'stage' => 'cold_pool',
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'توضیح',
        ]);

        $deathLead = $this->makeLead($this->makeCustomerWithUnit());
        $this->postJson("/admin/input-requests/{$deathLead->id}/reject", [
            'rejection_reason_id' => $reason->id,
            'destination' => 'death_pool',
        ])->assertNoContent();

        $this->assertDatabaseHas('leads', ['id' => $deathLead->id, 'stage' => 'death_pool']);
    }

    public function test_approve_to_specialist_requires_and_keeps_attached_prospector(): void
    {
        $evaluator = $this->makeEvaluator();
        $prospector = $this->makeAdmin('prospector@example.com', ['marketing.leads.prospector']);
        $this->actingAs($evaluator, 'admin-api');

        $lead = $this->makeLead($this->makeCustomerWithUnit());
        $this->attachProspector($lead, $prospector);

        $this->getJson("/admin/input-requests/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.marketing_specialist.id', $prospector->id)
            ->assertJsonPath('data.available_actions.assign_specialist', true)
            ->assertJsonPath('data.available_actions.team_lead', false);

        $this->postJson("/admin/input-requests/{$lead->id}/approve", [
            'action' => 'assign_specialist',
            'pool' => 'first_pool',
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_1_1')
            ->assertJsonPath('data.admin_id', $prospector->id);

        $this->assertDatabaseHas('lead_assignments', [
            'lead_id' => $lead->id,
            'admin_id' => $prospector->id,
            'role' => 'prospector',
            'released_at' => null,
        ]);

        $withoutSpecialist = $this->makeLead($this->makeCustomerWithUnit());
        $this->postJson("/admin/input-requests/{$withoutSpecialist->id}/approve", [
            'action' => 'assign_specialist',
            'pool' => 'first_pool',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('action');
    }

    public function test_team_lead_and_random_pool_require_no_attached_specialist(): void
    {
        $this->actingAs($this->makeEvaluator(), 'admin-api');
        $prospector = $this->makeAdmin('prospector@example.com', ['marketing.leads.prospector']);
        $teamLead = $this->makeTeamLead();
        $notTeamLead = $this->makeAdmin('not-team-lead@example.com', ['marketing.leads.prospector']);

        $teamLeadLead = $this->makeLead($this->makeCustomerWithUnit());
        $this->postJson("/admin/input-requests/{$teamLeadLead->id}/approve", [
            'action' => 'team_lead',
            'team_lead_id' => $notTeamLead->id,
            'pool' => 'first_pool',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('team_lead_id');

        $this->getJson("/admin/input-requests/{$teamLeadLead->id}")
            ->assertOk()
            ->assertJsonPath('data.team_leads.0.id', $teamLead->id)
            ->assertJsonPath('data.available_actions.team_lead', true);

        $this->postJson("/admin/input-requests/{$teamLeadLead->id}/approve", [
            'action' => 'team_lead',
            'team_lead_id' => $teamLead->id,
            'pool' => 'first_pool',
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_1_1')
            ->assertJsonPath('data.admin_id', null)
            ->assertJsonPath('data.is_pending_assignment', true);

        // sady: تخصیص team_lead فقط مسئول تخصیص است؛ بدون مالکیت و بدون تایمر SLA
        $this->assertDatabaseHas('lead_assignments', [
            'lead_id' => $teamLeadLead->id,
            'admin_id' => $teamLead->id,
            'role' => 'team_lead',
            'released_at' => null,
            'deadline' => null,
            'sla_minutes' => null,
        ]);
        $this->assertDatabaseHas('leads', [
            'id' => $teamLeadLead->id,
            'admin_id' => null,
        ]);

        $randomLead = $this->makeLead($this->makeCustomerWithUnit());
        $this->postJson("/admin/input-requests/{$randomLead->id}/approve", [
            'action' => 'random_pool',
            'pool' => 'first_pool',
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_1_1')
            ->assertJsonPath('data.admin_id', null);

        $attached = $this->makeLead($this->makeCustomerWithUnit());
        $this->attachProspector($attached, $prospector);

        $this->postJson("/admin/input-requests/{$attached->id}/approve", [
            'action' => 'team_lead',
            'team_lead_id' => $teamLead->id,
            'pool' => 'first_pool',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('action');
    }

    public function test_random_request_only_picks_funnel_1_1_leads(): void
    {
        $requester = $this->makeAdmin('requester@example.com', ['marketing.leads.manage']);
        $this->actingAs($requester, 'admin-api');

        $evaluationLead = $this->makeLead($this->makeCustomerWithUnit());
        $poolLead = $this->makeLead($this->makeCustomerWithUnit());
        $poolLead->update(['stage' => 'funnel_1_1']);

        // sady: لید در انتظار تخصیص (تخصیص فعال team_lead) از برداشت رندم مستثنی است
        $teamLead = $this->makeTeamLead('team-lead-pool@example.com');
        $pendingLead = $this->makeLead($this->makeCustomerWithUnit());
        $pendingLead->update(['stage' => 'funnel_1_1']);
        LeadAssignment::create([
            'lead_id' => $pendingLead->id,
            'customer_id' => $pendingLead->customer_id,
            'customer_user_id' => $pendingLead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $teamLead->id,
            'role' => 'team_lead',
            'stage' => 'funnel_1_1',
            'assigned_at' => now(),
        ]);

        $this->postJson('/admin/leads/request')
            ->assertOk()
            ->assertJsonPath('data.id', $poolLead->id);

        $this->assertDatabaseHas('leads', ['id' => $evaluationLead->id, 'stage' => 'lead', 'admin_id' => null]);
        $this->assertDatabaseHas('leads', ['id' => $pendingLead->id, 'stage' => 'funnel_1_1', 'admin_id' => null]);

        // sady: تنها لید باقی‌مانده در انتظار تخصیص است و درخواست رندم چیزی برنمی‌دارد
        $this->postJson('/admin/leads/request')->assertStatus(404);
    }

    public function test_team_lead_send_sets_pending_assignment_and_manual_assign_clears_it(): void
    {
        $evaluator = $this->makeEvaluator();
        $teamLead = $this->makeTeamLead('team-lead-pending@example.com');
        $manager = $this->makeAdmin('manager-pending@example.com', [
            'marketing.leads.manage',
            'marketing.leads.prospector-head',
        ]);
        $prospector = $this->makeAdmin('prospector-pending@example.com', ['marketing.leads.prospector']);
        $lead = $this->makeLead($this->makeCustomerWithUnit());

        $this->actingAs($evaluator, 'admin-api');
        $this->postJson("/admin/input-requests/{$lead->id}/approve", [
            'action' => 'team_lead',
            'team_lead_id' => $teamLead->id,
            'pool' => 'first_pool',
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_1_1')
            ->assertJsonPath('data.admin_id', null)
            ->assertJsonPath('data.is_pending_assignment', true);

        // sady: یادداشت ارزیابی متن «در انتظار تخصیص کارشناس» دارد
        $this->assertTrue(
            $lead->notes()->where('body', 'like', '%در انتظار تخصیص کارشناس%')->exists()
        );
        // sady: نوتیفیکیشن تیم لید متن «در انتظار تخصیص کارشناس» دارد
        $notification = $teamLead->notifications()->latest('id')->firstOrFail();
        $this->assertStringContainsString('در انتظار تخصیص کارشناس', (string) $notification->data['title']);
        $this->assertSame('lead_sent_to_team_lead', $notification->data['context']['key']);

        // sady: تا زمان تخصیص کارشناس can_manage=false و فقط مشاهده/تخصیص مجاز است
        $this->actingAs($manager, 'admin-api');
        $this->getJson("/admin/leads/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.is_pending_assignment', true)
            ->assertJsonPath('data.can_manage', false)
            ->assertJsonPath('data.can_assign', true);
        $this->putJson("/admin/leads/{$lead->id}", ['request_title' => 'Blocked'])->assertForbidden();

        // sady: تخصیص دستی به کارشناس مارکتینگ تگ «در انتظار تخصیص» را حذف و مالکیت را منتقل می‌کند
        $this->putJson("/admin/leads/{$lead->id}/assignee", ['assigned_admin_id' => $prospector->id])
            ->assertOk()
            ->assertJsonPath('data.admin_id', $prospector->id)
            ->assertJsonPath('data.is_pending_assignment', false);

        $this->assertDatabaseHas('lead_assignments', [
            'lead_id' => $lead->id,
            'admin_id' => $prospector->id,
            'role' => 'prospector',
            'released_at' => null,
        ]);
        $this->assertNotNull(
            LeadAssignment::where('lead_id', $lead->id)->where('role', 'team_lead')->firstOrFail()->released_at
        );

        $this->putJson("/admin/leads/{$lead->id}", ['request_title' => 'Allowed'])->assertOk();
    }

    public function test_crm_add_lead_enters_unified_evaluation_and_saves_negotiator(): void
    {
        $crm = $this->makeAdmin('crm-add@example.com', ['crm.customers.manage']);
        $negotiator = $this->makeAdmin('negotiator@example.com', ['sales.leads.negotiate']);
        $newNegotiator = $this->makeAdmin('negotiator2@example.com', ['sales.leads.negotiate']);
        $evaluator = $this->makeEvaluator();
        $source = InputSource::firstOrCreate(['name' => 'Source marketing'], ['is_active' => true]);

        $customer = $this->makeCustomerWithUnit('marketing');
        CustomerUnitNegotiator::create([
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
            'admin_id' => $negotiator->id,
            'assigned_at' => now(),
        ]);

        $this->actingAs($crm, 'admin-api');

        $leadId = $this->postJson("/admin/customers/{$customer->id}/leads", [
            'organizational_unit' => 'marketing',
            'full_name' => 'New Contact',
            'phone' => '09120000001',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.stage', 'lead')
            ->assertJsonPath('data.customer_locked', true)
            ->json('data.id');

        $this->actingAs($evaluator, 'admin-api');

        $ids = collect($this->getJson('/admin/input-requests?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($leadId));

        $this->getJson("/admin/input-requests/{$leadId}")
            ->assertOk()
            ->assertJsonPath('data.negotiator.id', $negotiator->id);

        $this->postJson("/admin/input-requests/{$leadId}/approve", [
            'action' => 'random_pool',
            'pool' => 'first_pool',
            'negotiator_id' => $newNegotiator->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_1_1');

        $this->assertDatabaseHas('customer_unit_negotiators', [
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
            'admin_id' => $newNegotiator->id,
        ]);
    }

    public function test_crm_add_lead_requires_unit_with_negotiator(): void
    {
        $crm = $this->makeAdmin('crm-add2@example.com', ['crm.customers.manage']);
        $source = InputSource::firstOrCreate(['name' => 'Source marketing'], ['is_active' => true]);
        $customer = $this->makeCustomerWithUnit('marketing');

        $this->actingAs($crm, 'admin-api');

        $this->postJson("/admin/customers/{$customer->id}/leads", [
            'organizational_unit' => 'marketing',
            'full_name' => 'New Contact',
            'phone' => '09120000002',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('organizational_unit');
    }

    public function test_crm_cartable_referral_requires_same_unit_purchase_and_crm_specialist(): void
    {
        $this->actingAs($this->makeEvaluator(), 'admin-api');

        $customer = $this->makeCustomerWithUnit('marketing');
        $crmSpecialist = $this->makeAdmin('crm@example.com', ['crm.leads.cartable.manage.own'], false, 'crm-specialist');
        CustomerUnitCrmSpecialist::create([
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
            'admin_id' => $crmSpecialist->id,
            'assigned_at' => now(),
        ]);

        // No delivered/evaluated order yet.
        $lead = $this->makeLead($customer);
        $this->postJson("/admin/input-requests/{$lead->id}/approve", ['action' => 'crm_cartable'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('action');

        $this->makeDeliveredEvaluatedOrder($customer, 'marketing');

        $this->getJson("/admin/input-requests/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.crm_referral.eligible', true)
            ->assertJsonPath('data.available_actions.crm_cartable', true);

        $this->postJson("/admin/input-requests/{$lead->id}/approve", ['action' => 'crm_cartable'])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_2_1')
            ->assertJsonPath('data.admin_id', $crmSpecialist->id)
            ->assertJsonPath('data.crm_specialist_id', $crmSpecialist->id);

        $lead->refresh();
        $this->assertNotNull($lead->crm_referred_at);
        $this->assertDatabaseHas('lead_assignments', [
            'lead_id' => $lead->id,
            'admin_id' => $crmSpecialist->id,
            'role' => 'crm_specialist',
            'released_at' => null,
        ]);

        $this->actingAs($crmSpecialist, 'admin-api');
        $ids = collect($this->getJson('/admin/crm/leads/my?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($lead->id));
    }

    public function test_crm_originated_lead_only_allows_crm_cartable_referral_without_purchase(): void
    {
        $this->actingAs($this->makeEvaluator(), 'admin-api');

        $crmSpecialist = $this->makeAdmin(
            'crm-origin@example.com',
            ['crm.leads.cartable.manage.own'],
            false,
            'crm-specialist',
        );
        $customer = $this->makeCustomerWithUnit('marketing');
        $lead = $this->makeLead($customer);
        $lead->update([
            'crm_specialist_id' => $crmSpecialist->id,
            'customer_locked' => true,
        ]);

        $this->getJson("/admin/input-requests/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.crm_referral.eligible', true)
            ->assertJsonPath('data.crm_referral.crm_specialist.id', $crmSpecialist->id)
            ->assertJsonPath('data.available_actions.crm_cartable', true)
            ->assertJsonPath('data.available_actions.assign_specialist', false)
            ->assertJsonPath('data.available_actions.team_lead', false)
            ->assertJsonPath('data.available_actions.random_pool', false);

        $this->postJson("/admin/input-requests/{$lead->id}/approve", [
            'action' => 'random_pool',
            'pool' => 'first_pool',
        ])->assertStatus(422)->assertJsonValidationErrors('action');

        $this->postJson("/admin/input-requests/{$lead->id}/approve", [
            'action' => 'crm_cartable',
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_2_1')
            ->assertJsonPath('data.admin_id', $crmSpecialist->id)
            ->assertJsonPath('data.crm_specialist_id', $crmSpecialist->id);
    }

    public function test_invalid_negotiator_binding_is_ignored_in_evaluation_brief(): void
    {
        $this->actingAs($this->makeEvaluator(), 'admin-api');

        $customer = $this->makeCustomerWithUnit('marketing');
        $nonNegotiator = $this->makeAdmin('non-negotiator@example.com', []);
        CustomerUnitNegotiator::create([
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
            'admin_id' => $nonNegotiator->id,
            'assigned_at' => now(),
        ]);

        $lead = $this->makeLead($customer);

        $this->getJson("/admin/input-requests/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.negotiator', null);
    }

    public function test_crm_referral_is_blocked_without_crm_specialist_or_same_unit_purchase(): void
    {
        $this->actingAs($this->makeEvaluator(), 'admin-api');

        $customer = $this->makeCustomerWithUnit('marketing');
        $this->makeDeliveredEvaluatedOrder($customer, 'marketing');

        // No CRM specialist binding.
        $noSpecialistLead = $this->makeLead($customer);
        $this->postJson("/admin/input-requests/{$noSpecialistLead->id}/approve", ['action' => 'crm_cartable'])
            ->assertStatus(422);

        // Purchase only in another unit.
        $customer2 = $this->makeCustomerWithUnit('marketing');
        $crmSpecialist = $this->makeAdmin('crm2@example.com', ['crm.leads.cartable.view']);
        CustomerUnitCrmSpecialist::create([
            'customer_id' => $customer2->id,
            'organization_unit' => 'marketing',
            'admin_id' => $crmSpecialist->id,
            'assigned_at' => now(),
        ]);

        $financeContact = $customer2->customerUsers()->create([
            'user_id' => User::create([
                'first_name' => 'Finance',
                'last_name' => 'Contact',
                'phone_number' => '09'.random_int(100000000, 999999999),
                'email' => 'finance'.Str::random(5).'@example.com',
                'password' => bcrypt('password'),
            ])->id,
            'organizational_unit' => 'finance',
            'is_default' => false,
        ]);
        $this->assertNotNull($financeContact);
        $this->makeDeliveredEvaluatedOrder($customer2, 'finance');

        $wrongUnitLead = $this->makeLead($customer2, 'marketing');
        $this->postJson("/admin/input-requests/{$wrongUnitLead->id}/approve", ['action' => 'crm_cartable'])
            ->assertStatus(422);
    }

    public function test_pending_assignment_stats_and_filter(): void
    {
        $manager = $this->makeAdmin('manager-pa@example.com', ['marketing.leads.manage']);
        $teamLead = $this->makeTeamLead('team-lead-pa@example.com');
        $prospector = $this->makeAdmin('prospector-pa@example.com', ['marketing.leads.prospector']);

        $pending = $this->makeLead($this->makeCustomerWithUnit());
        $pending->update(['stage' => 'funnel_1_1']);
        $this->assignTeamLead($pending, $teamLead);

        $pendingWithDiscrepancy = $this->makeLead($this->makeCustomerWithUnit());
        $pendingWithDiscrepancy->update([
            'stage' => 'funnel_1_1',
            'information_discrepancy' => true,
        ]);
        $this->assignTeamLead($pendingWithDiscrepancy, $teamLead);

        $released = $this->makeLead($this->makeCustomerWithUnit());
        $released->update(['stage' => 'funnel_1_1']);
        $this->assignTeamLead($released, $teamLead, released: true);

        $assigned = $this->makeLead($this->makeCustomerWithUnit());
        $assigned->update(['stage' => 'funnel_1_1', 'admin_id' => $prospector->id]);
        $this->assignTeamLead($assigned, $teamLead);

        $otherStage = $this->makeLead($this->makeCustomerWithUnit());
        $otherStage->update(['stage' => 'funnel_2_1']);
        $this->assignTeamLead($otherStage, $teamLead);

        $this->actingAs($manager, 'admin-api');

        $this->getJson('/admin/leads/stats')
            ->assertOk()
            ->assertJsonPath('data.pending_assignment', 2)
            ->assertJsonPath('data.funnel_1_1', 4);

        $pendingIds = [$pending->id, $pendingWithDiscrepancy->id];

        $ids = collect($this->getJson('/admin/leads?pending_assignment=1&per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertEqualsCanonicalizing($pendingIds, $ids->all());

        // Filter matches LeadResource.is_pending_assignment for every row.
        $rows = collect($this->getJson('/admin/leads?per_page=100')->assertOk()->json('data'));
        $this->assertCount(5, $rows);
        foreach ($rows as $row) {
            $this->assertSame(in_array($row['id'], $pendingIds, true), $row['is_pending_assignment']);
        }

        // Combines with discrepancy filter.
        $discrepancyIds = collect($this->getJson('/admin/leads?pending_assignment=1&discrepancy=1&per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertSame([$pendingWithDiscrepancy->id], $discrepancyIds->all());

        // Combines with stage filter.
        $this->getJson('/admin/leads?pending_assignment=1&stage=funnel_2_1&per_page=100')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Combines with sort and pagination.
        $this->getJson('/admin/leads?pending_assignment=1&sort_by=id&sort_dir=asc&per_page=1&page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pending->id)
            ->assertJsonPath('meta.total', 2);

        // Scope: a prospector without the pending leads does not see them.
        $this->actingAs($prospector, 'admin-api');
        $this->getJson('/admin/leads/stats')
            ->assertOk()
            ->assertJsonPath('data.pending_assignment', 0);
        $this->getJson('/admin/leads?pending_assignment=1&per_page=100')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
