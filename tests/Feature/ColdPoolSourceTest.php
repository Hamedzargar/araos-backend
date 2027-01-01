<?php

namespace Tests\Feature;

use App\Actions\Crm\SlaLeadAction;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\RejectionReason;
use App\Models\User;
use App\Support\NotificationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ColdPoolSourceTest extends TestCase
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

    protected function makeAdminWith(string $permission): Admin
    {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Scoped',
            'last_name' => 'Admin',
            'email' => Str::random(8).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->givePermissionTo($permission);

        return $admin;
    }

    protected function makeAdminWithRole(string $roleName, array $permissions = []): Admin
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'admin-api']);

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin-api']);
            $role->givePermissionTo($permission);
        }

        $admin = Admin::create([
            'first_name' => ucfirst($roleName),
            'last_name' => 'Admin',
            'email' => Str::random(8).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeLead(string $stage, array $overrides = []): Lead
    {
        $customer = Customer::create(['legal_name' => 'Customer '.Str::random(6)]);
        $user = User::create([
            'first_name' => 'Test',
            'last_name' => 'User',
            'phone_number' => '09'.random_int(100000000, 999999999),
            'email' => Str::random(8).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $customerUser = $customer->customerUsers()->create([
            'user_id' => $user->id,
            'organizational_unit' => 'marketing',
            'is_default' => true,
        ]);

        return Lead::create(array_merge([
            'customer_id' => $customer->id,
            'customer_user_id' => $customerUser->id,
            'stage' => $stage,
            'pool' => null,
        ], $overrides));
    }

    protected function makeReason(): RejectionReason
    {
        return RejectionReason::create(['context' => 'lead', 'title' => 'Rejected', 'is_active' => true]);
    }

    public function test_rejecting_a_sale_stage_lead_marks_cold_pool_source_sales_and_notifies_sales_manager(): void
    {
        $actor = $this->makeSuperAdmin();
        $salesManager = $this->makeAdminWith('sales.leads.super-negotiator');
        $lead = $this->makeLead('funnel_3', ['admin_id' => $actor->id]);
        $reason = $this->makeReason();

        app(NotificationSettings::class)->update('lead_sent_to_cold_pool', true);

        $this->actingAs($actor, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/reject", [
                'rejection_reason_id' => $reason->id,
                'rejection_notes' => 'Not a fit',
            ])
            ->assertNoContent();

        $lead->refresh();
        $this->assertSame('cold_pool', $lead->stage?->value);
        $this->assertSame('sales', $lead->cold_pool_source);

        $notification = $salesManager->notifications()->firstOrFail();
        $this->assertSame('lead_sent_to_cold_pool', $notification->data['context']['key']);
    }

    public function test_manual_reject_from_marketing_funnel_stages_marks_cold_pool_source_marketing(): void
    {
        $actor = $this->makeAdminWith('marketing.leads.manage');
        $reason = $this->makeReason();

        foreach (['funnel_1_1', 'funnel_2_1', 'funnel_2_2'] as $stage) {
            $lead = $this->makeLead($stage, ['admin_id' => $actor->id]);
            $assignment = LeadAssignment::create([
                'lead_id' => $lead->id,
                'customer_id' => $lead->customer_id,
                'customer_user_id' => $lead->customer_user_id,
                'organization_unit' => 'marketing',
                'admin_id' => $actor->id,
                'role' => 'prospector',
                'stage' => $stage,
                'assigned_at' => now(),
            ]);

            $this->actingAs($actor, 'admin-api')
                ->postJson("/admin/leads/{$lead->id}/reject", [
                    'rejection_reason_id' => $reason->id,
                    'rejection_notes' => 'Not a fit',
                ])
                ->assertNoContent();

            $lead->refresh();
            $this->assertSame('cold_pool', $lead->stage?->value);
            $this->assertSame('marketing', $lead->cold_pool_source);
            $this->assertSame($reason->id, $lead->rejection_reason_id);
            $this->assertSame('Not a fit', $lead->rejection_notes);
            $this->assertNotNull($assignment->fresh()->released_at);
            $this->assertTrue(
                $lead->notes()
                    ->where('side', 'marketing')
                    ->where('stage', $stage)
                    ->where('body', 'like', '%Not a fit%')
                    ->exists()
            );
        }
    }

    public function test_manual_reject_is_blocked_outside_allowed_stages_and_requires_can_manage(): void
    {
        $actor = $this->makeAdminWith('marketing.leads.manage');
        $reason = $this->makeReason();

        foreach (['lead', 'cold_pool'] as $stage) {
            $lead = $this->makeLead($stage, ['admin_id' => $actor->id]);

            $this->actingAs($actor, 'admin-api')
                ->postJson("/admin/leads/{$lead->id}/reject", [
                    'rejection_reason_id' => $reason->id,
                ])
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'manual_cold_not_allowed');

            $this->assertSame($stage, $lead->fresh()->stage?->value);
        }

        $superAdmin = $this->makeSuperAdmin();
        $deathLead = $this->makeLead('death_pool', ['admin_id' => $superAdmin->id]);
        $this->actingAs($superAdmin, 'admin-api')
            ->postJson("/admin/leads/{$deathLead->id}/reject", [
                'rejection_reason_id' => $reason->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'manual_cold_not_allowed');

        $viewer = $this->makeAdminWith('marketing.leads.view');
        $lead = $this->makeLead('funnel_1_1', ['admin_id' => $viewer->id]);
        $this->actingAs($viewer, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/reject", [
                'rejection_reason_id' => $reason->id,
            ])
            ->assertForbidden();

        // sady: لید در انتظار تخصیص can_manage=false دارد و قابل رد دستی نیست
        $teamLead = $this->makeAdminWithRole('marketing-team-lead');
        $pendingLead = $this->makeLead('funnel_1_1');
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

        $this->actingAs($actor, 'admin-api')
            ->postJson("/admin/leads/{$pendingLead->id}/reject", [
                'rejection_reason_id' => $reason->id,
            ])
            ->assertForbidden();
    }

    public function test_manual_reject_from_marketing_stage_keeps_crm_origin_in_crm_cold_pool(): void
    {
        $actor = $this->makeAdminWith('marketing.leads.manage');
        $crmManager = $this->makeAdminWith('crm.leads.pools.manage');
        $reason = $this->makeReason();
        $lead = $this->makeLead('funnel_2_1', [
            'admin_id' => $actor->id,
            'crm_referred_at' => now(),
        ]);

        app(NotificationSettings::class)->update('lead_sent_to_cold_pool', true);

        $this->actingAs($actor, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/reject", [
                'rejection_reason_id' => $reason->id,
            ])
            ->assertNoContent();

        $lead->refresh();
        $this->assertSame('cold_pool', $lead->stage?->value);
        $this->assertSame('crm', $lead->cold_pool_source);

        $notification = $crmManager->notifications()->firstOrFail();
        $this->assertSame('lead_sent_to_cold_pool', $notification->data['context']['key']);
    }

    public function test_marketing_sla_expiry_moves_lead_to_marketing_cold_pool(): void
    {
        $prospector = $this->makeAdminWith('marketing.leads.prospector');
        $lead = $this->makeLead('funnel_1_1', ['admin_id' => $prospector->id]);

        LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $prospector->id,
            'role' => 'prospector',
            'stage' => 'funnel_1_1',
            'assigned_at' => now()->subDays(2),
            'deadline' => now()->subHour(),
        ]);

        $moved = (new SlaLeadAction)->execute();

        $this->assertSame(1, $moved);

        $lead->refresh();
        $this->assertSame('cold_pool', $lead->stage?->value);
        $this->assertSame('marketing', $lead->cold_pool_source);
        $this->assertNull($lead->admin_id);

        $this->assertDatabaseHas('lead_assignments', [
            'lead_id' => $lead->id,
            'role' => 'prospector',
            'released_reason' => 'sla',
        ]);
    }

    public function test_marketing_sla_expiry_with_confirmed_discrepancy_goes_to_cold_pool(): void
    {
        $prospector = $this->makeAdminWith('marketing.leads.prospector');
        $lead = $this->makeLead('funnel_2_1', [
            'admin_id' => $prospector->id,
            'information_discrepancy' => true,
            'information_discrepancy_status' => Lead::DISCREPANCY_STATUS_CONFIRMED,
        ]);

        LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $prospector->id,
            'role' => 'prospector',
            'stage' => 'funnel_2_1',
            'assigned_at' => now()->subDays(2),
            'deadline' => now()->subHour(),
        ]);

        (new SlaLeadAction)->execute();

        $lead->refresh();
        $this->assertSame('cold_pool', $lead->stage?->value);
        $this->assertSame('marketing', $lead->cold_pool_source);
        $this->assertFalse((bool) $lead->death_pool_permanent);
        $this->assertNull($lead->admin_id);
    }

    public function test_sales_discrepancy_lead_reject_goes_to_cold_pool_and_can_move_to_returnable_death_pool(): void
    {
        $salesManager = $this->makeAdminWith('sales.leads.super-negotiator');
        $teamLead = $this->makeAdminWithRole('marketing-team-lead', [
            'marketing.leads.manage',
            'marketing.leads.pools.view',
            'marketing.leads.pools.manage',
            'marketing.leads.death-pool.view',
            'marketing.leads.death-pool.manage',
        ]);
        $reason = $this->makeReason();

        $lead = $this->makeLead('funnel_3', [
            'admin_id' => $salesManager->id,
            'information_discrepancy' => true,
            'information_discrepancy_status' => Lead::DISCREPANCY_STATUS_CONFIRMED,
        ]);

        $this->actingAs($salesManager, 'admin-api')
            ->postJson("/admin/sales/leads/{$lead->id}/reject", [
                'rejection_reason_id' => $reason->id,
            ])
            ->assertNoContent();

        $lead->refresh();
        $this->assertSame('cold_pool', $lead->stage?->value);
        $this->assertSame('sales', $lead->cold_pool_source);
        $this->assertNull($lead->admin_id);

        $this->actingAs($salesManager, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/send-to-death-pool")
            ->assertOk()
            ->assertJsonPath('data.stage', 'death_pool')
            ->assertJsonPath('data.death_pool_permanent', false);

        // sady: سرپرست تیم مارکتینگ می‌تواند لید را به کولد برگرداند؛ منبع sales حفظ می‌شود
        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/return-to-cold-pool")
            ->assertOk()
            ->assertJsonPath('data.stage', 'cold_pool')
            ->assertJsonPath('data.cold_pool_source', 'sales');
    }

    public function test_confirming_discrepancy_on_cold_sales_lead_stays_in_cold_pool(): void
    {
        $teamLead = $this->makeAdminWithRole('marketing-team-lead', [
            'marketing.leads.manage',
            'marketing.leads.death-pool.view',
            'marketing.leads.death-pool.manage',
        ]);
        $lead = $this->makeLead('cold_pool', [
            'cold_pool_source' => 'sales',
            'information_discrepancy' => true,
            'information_discrepancy_notes' => 'مغایرت تست',
        ]);

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/discrepancy-review", ['confirmed' => true])
            ->assertOk()
            ->assertJsonPath('data.stage', 'cold_pool')
            ->assertJsonPath('data.cold_pool_source', 'sales')
            ->assertJsonPath('data.death_pool_permanent', false);

        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'stage' => 'cold_pool',
            'cold_pool_source' => 'sales',
            'death_pool_permanent' => false,
        ]);
    }

    public function test_crm_sla_expiry_moves_lead_to_crm_cold_pool_and_manager_can_assign_back(): void
    {
        $crmSpecialist = $this->makeAdminWithRole('crm-specialist', ['crm.leads.cartable.manage.own']);
        $newSpecialist = $this->makeAdminWithRole('crm-specialist', ['crm.leads.cartable.manage.own']);
        $crmManager = $this->makeAdminWithRole('crm-manager', [
            'crm.leads.pools.view',
            'crm.leads.pools.manage',
            'crm.leads.cartable.manage.own',
        ]);

        $lead = $this->makeLead('funnel_2_1', [
            'admin_id' => $crmSpecialist->id,
            'crm_specialist_id' => $crmSpecialist->id,
            'crm_referred_at' => now(),
        ]);

        LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $crmSpecialist->id,
            'role' => 'crm_specialist',
            'stage' => 'funnel_2_1',
            'assigned_at' => now()->subDays(2),
            'deadline' => now()->subHour(),
        ]);

        (new SlaLeadAction)->execute();

        $lead->refresh();
        $this->assertSame('cold_pool', $lead->stage?->value);
        $this->assertSame('crm', $lead->cold_pool_source);
        $this->assertNull($lead->admin_id);

        $this->actingAs($crmManager, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/assign-crm-specialist", [
                'assigned_admin_id' => $newSpecialist->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_2_1')
            ->assertJsonPath('data.cold_pool_source', null)
            ->assertJsonPath('data.admin_id', $newSpecialist->id);

        $this->assertDatabaseHas('lead_assignments', [
            'lead_id' => $lead->id,
            'role' => 'crm_specialist',
            'admin_id' => $newSpecialist->id,
            'stage' => 'funnel_2_1',
            'released_at' => null,
        ]);
    }

    public function test_crm_cold_lead_with_confirmed_discrepancy_stays_in_cold_crm_and_death_is_permanent(): void
    {
        $crmSpecialist = $this->makeAdminWithRole('crm-specialist', ['crm.leads.cartable.manage.own']);
        $crmManager = $this->makeAdminWithRole('crm-manager', [
            'crm.leads.pools.view',
            'crm.leads.pools.manage',
        ]);
        $teamLead = $this->makeAdminWithRole('marketing-team-lead', [
            'marketing.leads.manage',
            'marketing.leads.pools.view',
            'marketing.leads.pools.manage',
            'marketing.leads.death-pool.view',
            'marketing.leads.death-pool.manage',
        ]);
        $lead = $this->makeLead('cold_pool', [
            'cold_pool_source' => 'crm',
            'crm_specialist_id' => $crmSpecialist->id,
            'crm_referred_at' => now(),
            'information_discrepancy' => true,
            'information_discrepancy_notes' => 'مغایرت CRM',
        ]);

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/discrepancy-review", ['confirmed' => true])
            ->assertOk()
            ->assertJsonPath('data.stage', 'cold_pool')
            ->assertJsonPath('data.cold_pool_source', 'crm')
            ->assertJsonPath('data.death_pool_permanent', false);

        // sady: ارسال به دد توسط مدیر CRM → دائمی و غیرقابل بازگشت
        $this->actingAs($crmManager, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/send-to-death-pool")
            ->assertOk()
            ->assertJsonPath('data.stage', 'death_pool')
            ->assertJsonPath('data.death_pool_permanent', true);

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/return-to-cold-pool")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'lead_death_pool_permanent');
    }

    public function test_crm_cold_lead_cannot_be_sent_to_evaluation_and_goes_permanent_on_death(): void
    {
        $crmManager = $this->makeAdminWithRole('crm-manager', [
            'crm.leads.pools.view',
            'crm.leads.pools.manage',
        ]);
        $deathManager = $this->makeAdminWith('marketing.leads.death-pool.manage');

        $lead = $this->makeLead('cold_pool', [
            'cold_pool_source' => 'crm',
            'crm_specialist_id' => $crmManager->id,
            'crm_referred_at' => now(),
        ]);

        $this->actingAs($crmManager, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/send-to-evaluation", [
                'notes' => 'Please evaluate',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('lead');

        $this->actingAs($crmManager, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/send-to-death-pool")
            ->assertOk()
            ->assertJsonPath('data.stage', 'death_pool')
            ->assertJsonPath('data.death_pool_permanent', true)
            ->assertJsonPath('data.admin_id', null);

        $this->actingAs($deathManager, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/return-to-cold-pool")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'lead_death_pool_permanent');
    }

    public function test_sales_death_return_keeps_sales_cold_pool(): void
    {
        $deathManager = $this->makeAdminWith('marketing.leads.death-pool.manage');
        $lead = $this->makeLead('death_pool', [
            'cold_pool_source' => 'sales',
            'death_pool_permanent' => false,
        ]);

        $this->actingAs($deathManager, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/return-to-cold-pool")
            ->assertOk()
            ->assertJsonPath('data.stage', 'cold_pool')
            ->assertJsonPath('data.cold_pool_source', 'sales');
    }

    public function test_sales_sourced_cold_lead_cannot_be_sent_to_evaluation(): void
    {
        $actor = $this->makeSuperAdmin();
        $lead = $this->makeLead('cold_pool', ['cold_pool_source' => 'sales']);

        $this->actingAs($actor, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/send-to-evaluation", [
                'notes' => 'Please evaluate',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('lead');
    }

    public function test_sales_manager_can_assign_sales_sourced_cold_lead_to_negotiator(): void
    {
        $salesManager = $this->makeAdminWith('sales.leads.super-negotiator');
        $negotiator = $this->makeAdminWith('sales.leads.negotiate');
        $lead = $this->makeLead('cold_pool', ['cold_pool_source' => 'sales']);

        $this->actingAs($salesManager, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/assign-sales-specialist", [
                'assigned_admin_id' => $negotiator->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_3')
            ->assertJsonPath('data.admin_id', $negotiator->id)
            ->assertJsonPath('data.cold_pool_source', null);

        $lead->refresh();
        $this->assertSame('funnel_3', $lead->stage?->value);
        $this->assertSame($negotiator->id, $lead->admin_id);
        $this->assertNull($lead->cold_pool_source);
    }

    public function test_assign_sales_specialist_requires_super_negotiator_permission(): void
    {
        $marketing = $this->makeAdminWith('marketing.leads.manage');
        $negotiator = $this->makeAdminWith('sales.leads.negotiate');
        $lead = $this->makeLead('cold_pool', ['cold_pool_source' => 'sales']);

        $this->actingAs($marketing, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/assign-sales-specialist", [
                'assigned_admin_id' => $negotiator->id,
            ])
            ->assertForbidden();
    }

    public function test_funnel_2_2_customer_site_requires_date_time_and_address(): void
    {
        $actor = $this->makeSuperAdmin();
        $lead = $this->makeLead('funnel_2_2', ['admin_id' => $actor->id]);

        $this->actingAs($actor, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/advance", [
                'connection_type' => 'customer_site',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'customer_site_suggested_date',
                'customer_site_suggested_time',
                'customer_site_address',
            ]);
    }

    public function test_funnel_2_2_showroom_requires_showroom_slot(): void
    {
        $actor = $this->makeSuperAdmin();
        $lead = $this->makeLead('funnel_2_2', ['admin_id' => $actor->id]);

        $this->actingAs($actor, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/advance", [
                'connection_type' => 'showroom',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('showroom_slot_id');
    }

    public function test_marketing_cold_lead_can_be_assigned_to_marketing_specialist_and_returns_to_previous_stage(): void
    {
        $teamLead = $this->makeAdminWithRole('marketing-team-lead', [
            'marketing.leads.manage',
            'marketing.leads.pools.view',
            'marketing.leads.pools.manage',
        ]);
        $specialist = $this->makeAdminWith('marketing.leads.prospector');
        $lead = $this->makeLead('cold_pool', ['cold_pool_source' => 'marketing']);

        LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $specialist->id,
            'role' => 'prospector',
            'stage' => 'funnel_2_2',
            'assigned_at' => now(),
            'released_at' => now(),
            'released_reason' => 'sla',
        ]);

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/assign-marketing-specialist", [
                'assigned_admin_id' => $specialist->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_2_2')
            ->assertJsonPath('data.cold_pool_source', null)
            ->assertJsonPath('data.admin_id', $specialist->id);

        $this->assertDatabaseHas('lead_assignments', [
            'lead_id' => $lead->id,
            'role' => 'prospector',
            'admin_id' => $specialist->id,
            'stage' => 'funnel_2_2',
            'released_at' => null,
        ]);

        // sady: کولد فروش/CRM از این مسیر قابل ارجاع نیست
        $salesCold = $this->makeLead('cold_pool', ['cold_pool_source' => 'sales']);
        $superAdmin = $this->makeSuperAdmin();

        $this->actingAs($superAdmin, 'admin-api')
            ->postJson("/admin/leads/{$salesCold->id}/assign-marketing-specialist", [
                'assigned_admin_id' => $specialist->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('lead');
    }

    public function test_previous_leads_returns_full_chain_of_previous_leads(): void
    {
        $evaluator = $this->makeAdminWith('marketing.input-requests.view');
        $a = $this->makeLead('death_pool', [
            'cold_pool_source' => 'marketing',
            'death_pool_permanent' => true,
        ]);
        $b = $this->makeLead('death_pool', [
            'cold_pool_source' => 'marketing',
            'death_pool_permanent' => true,
            'previous_lead_id' => $a->id,
        ]);
        $c = $this->makeLead('lead', [
            'pool' => 'first_pool',
            'previous_lead_id' => $b->id,
        ]);

        $this->actingAs($evaluator, 'admin-api');

        $this->getJson("/admin/leads/{$c->id}/previous-lead")
            ->assertOk()
            ->assertJsonPath('data.id', $b->id);

        $this->getJson("/admin/leads/{$c->id}/previous-leads")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.lead.id', $b->id)
            ->assertJsonPath('data.1.lead.id', $a->id)
            ->assertJsonStructure(['data' => [['lead', 'notes', 'meetings']]]);
    }

    public function test_marketing_team_lead_can_view_sales_cold_lead_but_cannot_assign_generic(): void
    {
        $teamLead = $this->makeAdminWithRole('marketing-team-lead', [
            'marketing.leads.manage',
            'marketing.leads.pools.view',
            'marketing.leads.pools.manage',
            'marketing.leads.prospector-head',
        ]);
        $negotiator = $this->makeAdminWith('sales.leads.negotiate');
        $lead = $this->makeLead('cold_pool', ['cold_pool_source' => 'sales']);

        $this->actingAs($teamLead, 'admin-api');

        $ids = collect($this->getJson('/admin/leads?stage=cold_pool&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($lead->id));

        $this->getJson("/admin/leads/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.can_assign', false)
            ->assertJsonPath('data.can_manage', false);

        $this->putJson("/admin/leads/{$lead->id}/assignee", [
            'assigned_admin_id' => $negotiator->id,
        ])->assertForbidden();

        // sady: حتی superadmin هم تخصیص عمومی روی کولد فروش ندارد
        $superAdmin = $this->makeSuperAdmin();
        $this->actingAs($superAdmin, 'admin-api');

        $this->getJson("/admin/leads/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.can_assign', false);

        $this->putJson("/admin/leads/{$lead->id}/assignee", [
            'assigned_admin_id' => $negotiator->id,
        ])->assertForbidden();
    }

    public function test_sla_expiry_records_automatic_note_for_each_destination(): void
    {
        $prospector = $this->makeAdminWith('marketing.leads.prospector');
        $marketingLead = $this->makeLead('funnel_1_1', ['admin_id' => $prospector->id]);
        LeadAssignment::create([
            'lead_id' => $marketingLead->id,
            'customer_id' => $marketingLead->customer_id,
            'customer_user_id' => $marketingLead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $prospector->id,
            'role' => 'prospector',
            'stage' => 'funnel_1_1',
            'assigned_at' => now()->subDays(2),
            'deadline' => now()->subHour(),
        ]);

        $discrepancyLead = $this->makeLead('funnel_2_1', [
            'admin_id' => $prospector->id,
            'information_discrepancy' => true,
            'information_discrepancy_status' => Lead::DISCREPANCY_STATUS_CONFIRMED,
        ]);
        LeadAssignment::create([
            'lead_id' => $discrepancyLead->id,
            'customer_id' => $discrepancyLead->customer_id,
            'customer_user_id' => $discrepancyLead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $prospector->id,
            'role' => 'prospector',
            'stage' => 'funnel_2_1',
            'assigned_at' => now()->subDays(2),
            'deadline' => now()->subHour(),
        ]);

        $crmSpecialist = $this->makeAdminWithRole('crm-specialist', ['crm.leads.cartable.manage.own']);
        $crmLead = $this->makeLead('funnel_2_1', [
            'admin_id' => $crmSpecialist->id,
            'crm_specialist_id' => $crmSpecialist->id,
            'crm_referred_at' => now(),
        ]);
        LeadAssignment::create([
            'lead_id' => $crmLead->id,
            'customer_id' => $crmLead->customer_id,
            'customer_user_id' => $crmLead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $crmSpecialist->id,
            'role' => 'crm_specialist',
            'stage' => 'funnel_2_1',
            'assigned_at' => now()->subDays(2),
            'deadline' => now()->subHour(),
        ]);

        $this->assertSame(3, (new SlaLeadAction)->execute());

        $marketingNote = $marketingLead->notes()->latest('id')->firstOrFail();
        $this->assertSame('funnel_1_1', $marketingNote->context);
        $this->assertSame('funnel_1_1', $marketingNote->stage);
        $this->assertSame('marketing', $marketingNote->side);
        $this->assertNull($marketingNote->noted_by);
        $this->assertStringContainsString('استخر سرد مارکتینگ', $marketingNote->body);

        $discrepancyNote = $discrepancyLead->notes()->latest('id')->firstOrFail();
        $this->assertSame('marketing', $discrepancyNote->side);
        $this->assertNull($discrepancyNote->noted_by);
        $this->assertStringContainsString('استخر سرد مارکتینگ', $discrepancyNote->body);

        $crmNote = $crmLead->notes()->latest('id')->firstOrFail();
        $this->assertSame('funnel_2_1', $crmNote->context);
        $this->assertSame('crm', $crmNote->side);
        $this->assertNull($crmNote->noted_by);
        $this->assertStringContainsString('استخر سرد CRM', $crmNote->body);
    }

    public function test_removed_cold_lead_correction_endpoints_return_not_found(): void
    {
        $teamLead = $this->makeAdminWithRole('marketing-team-lead', [
            'marketing.leads.manage',
            'marketing.leads.pools.view',
            'marketing.leads.pools.manage',
        ]);
        $lead = $this->makeLead('cold_pool', ['cold_pool_source' => 'marketing']);

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/correct-cold-lead", [])
            ->assertNotFound();

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/correct-crm-cold-lead", [])
            ->assertNotFound();
    }
}
