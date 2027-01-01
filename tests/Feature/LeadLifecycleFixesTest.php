<?php

namespace Tests\Feature;

use App\Actions\Crm\CheckCrmReferralEligibilityAction;
use App\Actions\Crm\CheckUnitAvailabilityAction;
use App\Actions\Crm\ColdPoolLeadAction;
use App\Actions\Crm\InvoiceLeadAction;
use App\Actions\Crm\QualifyLeadAction;
use App\Actions\Crm\ResolveEvaluationCustomerAction;
use App\Actions\Crm\ResolveLeadAssignmentAction;
use App\Actions\Crm\ReturnLeadToPoolAction;
use App\Actions\Crm\ReviveLeadAction;
use App\Actions\Crm\SlaLeadAction;
use App\Actions\PreInvoice\CancelPreInvoiceAction;
use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\City;
use App\Models\CrmSlaStage;
use App\Models\Customer;
use App\Models\CustomerDelivery;
use App\Models\CustomerUnitCrmSpecialist;
use App\Models\InputSource;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\RejectionReason;
use App\Models\State;
use App\Models\User;
use App\Support\LeadAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeadLifecycleFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(string $email = 'admin@example.com', array $permissions = [], ?string $role = null): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => $email,
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        if ($role !== null) {
            $roleModel = Role::firstOrCreate(['name' => $role, 'guard_name' => 'admin-api']);
            $admin->assignRole($roleModel);
        }

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin-api']);
            $admin->givePermissionTo($permission);
        }

        return $admin;
    }

    protected function makeSuperAdmin(): Admin
    {
        return $this->makeAdmin('super@example.com', [], 'super-admin');
    }

    protected function makeLead(string $stage = 'funnel_3', array $overrides = []): Lead
    {
        $customer = Customer::create([
            'legal_name' => 'شرکت '.Str::random(5),
            'trade_name' => 'برند '.Str::random(5),
        ]);

        $user = User::create([
            'first_name' => 'Test',
            'last_name' => 'User',
            'phone_number' => '09'.random_int(100000000, 999999999),
            'email' => 'user'.Str::random(5).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $customerUser = $customer->customerUsers()->create([
            'user_id' => $user->id,
            'organizational_unit' => 'marketing',
            'is_default' => true,
        ]);

        $source = InputSource::firstOrCreate(['name' => 'Source '.Str::random(5)], ['is_active' => true]);

        return Lead::create(array_merge([
            'customer_id' => $customer->id,
            'customer_user_id' => $customerUser->id,
            'input_source_id' => $source->id,
            'stage' => $stage,
        ], $overrides));
    }

    protected function makeReason(string $context = 'lead'): RejectionReason
    {
        return RejectionReason::create([
            'context' => $context,
            'title' => 'دلیل '.Str::random(4),
            'is_active' => true,
        ]);
    }

    protected function makeSla(string $key, int|float $hours): void
    {
        CrmSlaStage::updateOrCreate(
            ['key' => $key],
            ['name' => $key, 'deadline_hours' => $hours, 'warning_percent' => 50],
        );
    }

    protected function activeAssignment(Lead $lead, Admin $admin, string $role, string $stage): LeadAssignment
    {
        return LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => $lead->customerUser?->organizational_unit,
            'admin_id' => $admin->id,
            'role' => $role,
            'stage' => $stage,
            'assigned_at' => now(),
        ]);
    }

    public function test_invoice_lead_starts_funnel_4_sla_timer(): void
    {
        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin, 'admin-api');
        $this->makeSla('funnel_3', 24);
        $this->makeSla('funnel_4', 12);

        $lead = $this->makeLead('funnel_3', ['admin_id' => $admin->id]);
        $this->activeAssignment($lead, $admin, 'negotiator', 'funnel_3');

        $lead = (new InvoiceLeadAction)->execute($lead);

        $assignment = LeadAssignment::where('lead_id', $lead->id)->whereNull('released_at')->latest('id')->firstOrFail();

        $this->assertSame('funnel_4', $lead->stage?->value);
        $this->assertSame('funnel_4', $assignment->stage);
        $this->assertNotNull($assignment->deadline);
        $this->assertSame(720, $assignment->sla_minutes);
        $this->assertTrue($assignment->deadline->greaterThan(now()->addHours(11)));
    }

    public function test_cancel_pre_invoice_resets_sla_for_funnel_3_and_cancelled(): void
    {
        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin, 'admin-api');
        $reason = $this->makeReason('pre_invoice');

        $lead = $this->makeLead('funnel_4', [
            'admin_id' => $admin->id,
            'sla_expired_at' => now(),
        ]);
        $assignment = $this->activeAssignment($lead, $admin, 'negotiator', 'funnel_4');
        $assignment->update(['deadline' => now()->addHours(5), 'sla_minutes' => 300]);

        $invoice = Invoice::create([
            'lead_id' => $lead->id,
            'pre_invoice_code' => (string) random_int(10000, 99999),
            'customer_id' => $lead->customer_id,
            'status' => 'pre_invoice',
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'internal',
            'payment_mode' => 'full',
        ]);

        (new CancelPreInvoiceAction)->execute($invoice, $reason->id, null, 0, $admin->id);

        $lead->refresh();
        $assignment->refresh();
        $this->assertSame('funnel_3', $lead->stage?->value);
        $this->assertNull($lead->sla_expired_at);
        $this->assertSame('funnel_3', $assignment->stage);
        $this->assertNull($assignment->deadline);
        $this->assertNull($assignment->sla_minutes);

        // A converted invoice cancelled after finance moves the lead to `cancelled` and clears the timer.
        $convertedLead = $this->makeLead('funnel_5', [
            'admin_id' => $admin->id,
            'sla_expired_at' => now(),
        ]);
        $convertedAssignment = $this->activeAssignment($convertedLead, $admin, 'negotiator', 'funnel_5');
        $convertedAssignment->update(['deadline' => now()->addHours(5), 'sla_minutes' => 300]);

        $convertedInvoice = Invoice::create([
            'lead_id' => $convertedLead->id,
            'pre_invoice_code' => (string) random_int(10000, 99999),
            'customer_id' => $convertedLead->customer_id,
            'status' => 'finance_approved',
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'internal',
            'payment_mode' => 'full',
        ]);

        (new CancelPreInvoiceAction)->execute($convertedInvoice, $reason->id, null, 0, $admin->id);

        $convertedLead->refresh();
        $convertedAssignment->refresh();
        $this->assertSame('cancelled', $convertedLead->stage?->value);
        $this->assertNull($convertedLead->sla_expired_at);
        $this->assertNull($convertedAssignment->deadline);
        $this->assertNull($convertedAssignment->sla_minutes);
    }

    public function test_revive_applies_new_sla_and_clears_sla_expired_at(): void
    {
        $admin = $this->makeSuperAdmin();
        $prospector = $this->makeAdmin('prospector@example.com', ['marketing.leads.prospector']);
        $this->actingAs($admin, 'admin-api');

        $lead = $this->makeLead('cold_pool', [
            'cold_pool_source' => 'marketing',
            'admin_id' => $admin->id,
            'sla_expired_at' => now(),
        ]);
        $this->activeAssignment($lead, $admin, 'prospector', 'funnel_2_1');

        $revived = (new ReviveLeadAction)->execute($lead, null, 6, null);

        $this->assertSame('funnel_1_1', $revived->stage?->value);
        $this->assertSame(6, $revived->revive_sla_hours);
        $this->assertNull($revived->sla_expired_at);
        $this->assertNull($revived->admin_id);

        $assignment = (new ResolveLeadAssignmentAction)->assign(
            $revived->fresh(),
            $prospector,
            'prospector',
            'funnel_1_1',
            force: true,
        );

        $this->assertSame(360, $assignment->sla_minutes);
        $this->assertNotNull($assignment->deadline);
        $this->assertNull($revived->fresh()->revive_sla_hours);
    }

    public function test_revive_fractional_new_sla_is_applied_to_next_assignment(): void
    {
        $admin = $this->makeSuperAdmin();
        $prospector = $this->makeAdmin('prospector@example.com', ['marketing.leads.prospector']);
        $this->actingAs($admin, 'admin-api');

        $lead = $this->makeLead('cold_pool', [
            'cold_pool_source' => 'marketing',
            'admin_id' => $admin->id,
        ]);
        $this->activeAssignment($lead, $admin, 'prospector', 'funnel_2_1');

        $this->postJson("/admin/leads/{$lead->id}/revive", [
            'new_sla' => 0.01,
            'notes' => 'تست SLA کسری',
        ])->assertOk()
            ->assertJsonPath('data.stage', 'funnel_1_1');

        $revived = $lead->fresh();
        $this->assertSame(0.01, $revived->revive_sla_hours);

        $assignment = (new ResolveLeadAssignmentAction)->assign(
            $revived,
            $prospector,
            'prospector',
            'funnel_1_1',
            force: true,
        );

        $this->assertSame(0.6, $assignment->sla_minutes);
        $this->assertTrue($assignment->deadline->between(now()->addSeconds(30), now()->addSeconds(40)));
        $this->assertNull($revived->fresh()->revive_sla_hours);
    }

    public function test_fractional_sla_hours_apply_to_assignment(): void
    {
        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin, 'admin-api');
        $this->makeSla('funnel_2_1', 0.1);

        $lead = $this->makeLead('funnel_1_1', ['admin_id' => $admin->id]);

        $assignment = (new ResolveLeadAssignmentAction)->assign(
            $lead,
            $admin,
            'prospector',
            'funnel_2_1',
            force: true,
        );

        $this->assertSame(6, $assignment->sla_minutes);
        $this->assertTrue($assignment->deadline->between(now()->addSeconds(350), now()->addSeconds(361)));
    }

    public function test_funnel_1_1_to_2_1_advance_resets_sla_deadline_to_new_stage(): void
    {
        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin, 'admin-api');
        $this->makeSla('funnel_1_1', 24);
        $this->makeSla('funnel_2_1', 0.1);

        $lead = $this->makeLead('funnel_1_1', ['admin_id' => $admin->id]);
        $assignment = $this->activeAssignment($lead, $admin, 'prospector', 'funnel_1_1');
        $assignment->update([
            'assigned_at' => now()->subHour(),
            'deadline' => now()->addHours(23),
            'sla_minutes' => 24 * 60,
        ]);

        $state = State::create(['name' => 'تهران']);
        $city = City::create(['state_id' => $state->id, 'name' => 'تهران']);

        $before = now();

        $response = $this->postJson("/admin/leads/{$lead->id}/advance", [
            'phone' => '09120000000',
            'organizational_position' => 'manager',
            'industry' => 'it_tech',
            'city_id' => $city->id,
            'address_detail' => 'خیابان ولیعصر، پلاک ۱',
        ])->assertOk()->assertJsonPath('data.stage', 'funnel_2_1');

        $assignment->refresh();

        $this->assertSame('funnel_2_1', $assignment->stage);
        $this->assertSame(6, $assignment->sla_minutes);
        $this->assertTrue($assignment->deadline->between(
            $before->copy()->addSeconds(350),
            $before->copy()->addSeconds(361),
        ));
        $this->assertSame($assignment->deadline->toIso8601String(), $response->json('data.sla_deadline'));
        $this->assertSame(6, $response->json('data.sla_minutes'));
        $this->assertSame('funnel_2_1', $response->json('data.assignments.0.stage'));
    }

    public function test_overdue_sla_blocks_funnel_2_1_advance_and_moves_lead_to_cold_pool(): void
    {
        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin, 'admin-api');
        $this->makeSla('funnel_2_1', 24);
        $this->makeSla('funnel_2_2', 24);

        $lead = $this->makeLead('funnel_2_1', ['admin_id' => $admin->id]);
        $assignment = $this->activeAssignment($lead, $admin, 'prospector', 'funnel_2_1');
        $assignment->update([
            'assigned_at' => now()->subHours(25),
            'deadline' => now()->subMinute(),
            'sla_minutes' => 24 * 60,
        ]);

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'order_size' => 'large',
            'request_title' => 'درخواست تست',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('lead');

        $lead->refresh();
        $this->assertSame('cold_pool', $lead->stage?->value);
        $this->assertSame('marketing', $lead->cold_pool_source);
        $this->assertNull($lead->admin_id);
        $this->assertSame('sla', $assignment->fresh()->released_reason);
        $this->assertSame('funnel_2_1', $lead->notes()->latest('id')->firstOrFail()->context);
    }

    public function test_future_short_sla_deadline_is_not_expired_early(): void
    {
        $admin = $this->makeSuperAdmin();
        $lead = $this->makeLead('funnel_1_1', ['admin_id' => $admin->id]);
        $assignment = $this->activeAssignment($lead, $admin, 'prospector', 'funnel_1_1');
        $assignment->update([
            'assigned_at' => now(),
            'deadline' => now()->addMinutes(3),
            'sla_minutes' => 3,
        ]);

        $this->assertSame(0, (new SlaLeadAction)->execute());

        $lead->refresh();
        $this->assertSame('funnel_1_1', $lead->stage?->value);
        $this->assertNull($assignment->fresh()->released_at);
    }

    public function test_future_short_sla_deadline_does_not_block_advance(): void
    {
        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin, 'admin-api');
        $this->makeSla('funnel_2_2', 0.05);

        $lead = $this->makeLead('funnel_2_1', ['admin_id' => $admin->id]);
        $assignment = $this->activeAssignment($lead, $admin, 'prospector', 'funnel_2_1');
        $assignment->update([
            'assigned_at' => now(),
            'deadline' => now()->addMinutes(3),
            'sla_minutes' => 3,
        ]);

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'order_size' => 'large',
            'purchase_intent' => 'approved_budget_defined_time',
            'request_title' => 'درخواست تست',
        ])->assertOk()->assertJsonPath('data.stage', 'funnel_2_2');

        $this->assertSame('funnel_2_2', $lead->fresh()->stage?->value);
    }

    public function test_return_to_pool_clears_sla_expired_at(): void
    {
        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin, 'admin-api');

        $lead = $this->makeLead('funnel_2_1', [
            'admin_id' => $admin->id,
            'sla_expired_at' => now(),
            'revive_sla_hours' => 4,
        ]);
        $this->activeAssignment($lead, $admin, 'prospector', 'funnel_2_1');

        $lead = (new ReturnLeadToPoolAction)->execute($lead);

        $this->assertSame('funnel_1_1', $lead->stage?->value);
        $this->assertNull($lead->sla_expired_at);
        $this->assertNull($lead->revive_sla_hours);
        $this->assertNull($lead->admin_id);
    }

    public function test_assign_marketing_specialist_clears_crm_fields(): void
    {
        $admin = $this->makeSuperAdmin();
        $crm = $this->makeAdmin('crm@example.com', [], 'crm-specialist');
        $specialist = $this->makeAdmin('marketing@example.com', ['marketing.leads.prospector']);
        $this->actingAs($admin, 'admin-api');

        $lead = $this->makeLead('cold_pool', [
            'cold_pool_source' => 'marketing',
            'crm_specialist_id' => $crm->id,
            'crm_referred_at' => now(),
            'sla_expired_at' => now(),
        ]);

        $lead = (new ColdPoolLeadAction)->assignToMarketingSpecialist($lead, $specialist, $admin->id);

        $this->assertNull($lead->crm_specialist_id);
        $this->assertNull($lead->crm_referred_at);
        $this->assertNull($lead->cold_pool_source);
        $this->assertNull($lead->sla_expired_at);
    }

    public function test_send_to_evaluation_clears_cold_pool_source(): void
    {
        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin, 'admin-api');

        $lead = $this->makeLead('cold_pool', [
            'cold_pool_source' => 'marketing',
            'sla_expired_at' => now(),
        ]);

        $lead = (new ColdPoolLeadAction)->sendToEvaluation($lead, ['notes' => 'send to evaluation'], $admin->id);

        $this->assertSame('lead', $lead->stage?->value);
        $this->assertNull($lead->cold_pool_source);
        $this->assertNull($lead->sla_expired_at);
    }

    public function test_qualify_reject_routes_crm_origin_and_discrepancy_leads(): void
    {
        $admin = $this->makeSuperAdmin();
        $crm = $this->makeAdmin('crm@example.com', [], 'crm-specialist');
        $this->actingAs($admin, 'admin-api');
        $reason = $this->makeReason();

        $crmLead = $this->makeLead('lead', ['crm_specialist_id' => $crm->id]);
        $this->assertTrue($crmLead->isCrmOrigin());
        $this->assertTrue($crmLead->isCrmOriginated());
        $this->assertTrue(LeadAccess::isCrmLead($crmLead));

        $crmLead = (new QualifyLeadAction)->reject($crmLead, $reason->id, null, LeadStage::DeathPool);
        $this->assertSame('cold_pool', $crmLead->stage?->value);
        $this->assertSame('crm', $crmLead->cold_pool_source);

        $discrepant = $this->makeLead('lead', [
            'information_discrepancy' => true,
            'information_discrepancy_status' => Lead::DISCREPANCY_STATUS_CONFIRMED,
        ]);
        $discrepant = (new QualifyLeadAction)->reject($discrepant, $reason->id, null, LeadStage::ColdPool);
        $this->assertSame('cold_pool', $discrepant->stage?->value);
        $this->assertFalse((bool) $discrepant->death_pool_permanent);
        $this->assertSame('marketing', $discrepant->cold_pool_source);

        $death = $this->makeLead('lead');
        $death = (new QualifyLeadAction)->reject($death, $reason->id, null, LeadStage::DeathPool);
        $this->assertSame('death_pool', $death->stage?->value);
        $this->assertFalse((bool) $death->death_pool_permanent);
        $this->assertSame('marketing', $death->cold_pool_source);

        $plain = $this->makeLead('lead');
        $plain = (new QualifyLeadAction)->reject($plain, $reason->id, null, LeadStage::ColdPool);
        $this->assertSame('cold_pool', $plain->stage?->value);
        $this->assertSame('marketing', $plain->cold_pool_source);
    }

    public function test_send_to_death_pool_sets_crm_source_and_clears_sla(): void
    {
        $admin = $this->makeSuperAdmin();
        $crm = $this->makeAdmin('crm@example.com', [], 'crm-specialist');
        $this->actingAs($admin, 'admin-api');

        $lead = $this->makeLead('cold_pool', [
            'cold_pool_source' => 'crm',
            'crm_specialist_id' => $crm->id,
            'crm_referred_at' => now(),
            'sla_expired_at' => now(),
        ]);

        $lead = (new ColdPoolLeadAction)->sendToDeathPool($lead);

        $this->assertSame('death_pool', $lead->stage?->value);
        $this->assertSame('crm', $lead->cold_pool_source);
        $this->assertTrue((bool) $lead->death_pool_permanent);
        $this->assertNull($lead->sla_expired_at);
    }

    public function test_resolve_evaluation_customer_merges_existing_customer_user(): void
    {
        $lead = $this->makeLead('funnel_2_2');
        $oldRelation = $lead->customerUser;

        $existing = Customer::create([
            'legal_name' => 'Existing Co',
            'trade_name' => 'Existing',
        ]);
        $existingRelation = $existing->customerUsers()->create([
            'user_id' => $oldRelation->user_id,
            'organizational_unit' => 'marketing',
            'is_default' => true,
        ]);

        $lead = (new ResolveEvaluationCustomerAction)->execute($lead, $existing->id);

        $this->assertSame($existing->id, $lead->customer_id);
        $this->assertSame($existingRelation->id, $lead->customer_user_id);
        $this->assertTrue((bool) $lead->customer_locked);
        $this->assertDatabaseMissing('customer_user', ['id' => $oldRelation->id]);
    }

    public function test_check_unit_availability_uses_assignment_snapshot(): void
    {
        $lead = $this->makeLead('cold_pool');
        $this->activeAssignment($lead, $this->makeSuperAdmin(), 'prospector', 'funnel_1_1')
            ->update(['released_at' => now(), 'released_reason' => 'manual']);

        // Make the contact's current unit different from the assignment snapshot.
        $lead->customerUser->update(['organizational_unit' => 'sales']);
        $lead->update(['admin_id' => null]);

        $this->assertFalse((new CheckUnitAvailabilityAction)->execute((int) $lead->customer_id, 'marketing'));
        $this->assertTrue((new CheckUnitAvailabilityAction)->execute((int) $lead->customer_id, 'sales'));
    }

    public function test_crm_referral_eligibility_uses_invoice_unit_snapshot(): void
    {
        $customer = Customer::create(['legal_name' => 'Co', 'trade_name' => 'Co']);
        $targetUser = User::create([
            'first_name' => 'Target',
            'last_name' => 'Contact',
            'phone_number' => '09120000001',
            'email' => 'target@example.com',
            'password' => bcrypt('password'),
        ]);
        $targetContact = $customer->customerUsers()->create([
            'user_id' => $targetUser->id,
            'organizational_unit' => 'marketing',
            'is_default' => true,
        ]);
        $targetLead = Lead::create([
            'customer_id' => $customer->id,
            'customer_user_id' => $targetContact->id,
            'stage' => 'lead',
        ]);

        $invoiceUser = User::create([
            'first_name' => 'Invoice',
            'last_name' => 'Contact',
            'phone_number' => '09120000002',
            'email' => 'invoice@example.com',
            'password' => bcrypt('password'),
        ]);
        $invoiceContact = $customer->customerUsers()->create([
            'user_id' => $invoiceUser->id,
            'organizational_unit' => 'sales',
            'is_default' => false,
        ]);
        $invoiceLead = Lead::create([
            'customer_id' => $customer->id,
            'customer_user_id' => $invoiceContact->id,
            'stage' => 'funnel_5',
        ]);

        Invoice::create([
            'lead_id' => $invoiceLead->id,
            'pre_invoice_code' => '55555',
            'customer_id' => $customer->id,
            'customer_user_id' => $invoiceContact->id,
            'organization_unit' => 'marketing',
            'status' => 'completed',
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'internal',
            'payment_mode' => 'full',
            'qualification_completed_at' => now(),
        ]);

        $invoice = Invoice::where('lead_id', $invoiceLead->id)->firstOrFail();
        CustomerDelivery::create([
            'invoice_id' => $invoice->id,
            'receiver_name' => 'Receiver',
            'quantity' => 1,
            'delivered_at' => now(),
        ]);

        $crm = $this->makeAdmin('crm@example.com', [], 'crm-specialist');
        CustomerUnitCrmSpecialist::create([
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
            'admin_id' => $crm->id,
            'assigned_at' => now(),
        ]);

        $result = (new CheckCrmReferralEligibilityAction)->execute($targetLead);

        $this->assertTrue($result['has_successful_purchase']);
        $this->assertTrue($result['eligible']);
    }

    public function test_pool_only_actions_return_422_for_sale_stages_and_crm_cold_pool(): void
    {
        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin, 'admin-api');

        $saleLead = $this->makeLead('funnel_3', ['admin_id' => $admin->id]);

        $this->postJson("/admin/leads/{$saleLead->id}/revive", [])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'lead_sale_stage_not_revivable');

        $this->postJson("/admin/leads/{$saleLead->id}/return-to-pool")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'lead_sale_stage_not_poolable');

        $invoicedLead = $this->makeLead('invoiced', ['admin_id' => $admin->id]);

        $this->postJson("/admin/leads/{$invoicedLead->id}/revive", [])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'lead_sale_stage_not_revivable');

        $crmCold = $this->makeLead('cold_pool', ['cold_pool_source' => 'crm']);

        $this->postJson("/admin/leads/{$crmCold->id}/revive", [])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'lead_crm_cold_not_revivable');

        $this->postJson("/admin/leads/{$crmCold->id}/return-to-pool")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'lead_crm_cold_not_poolable');
    }

    public function test_request_lead_permission_is_enforced_on_customer_lead_endpoints(): void
    {
        $customer = Customer::create(['legal_name' => 'Co', 'trade_name' => 'Co']);
        $source = InputSource::create(['name' => 'Source', 'is_active' => true]);

        $leadViewer = $this->makeAdmin('viewer@example.com', ['crm.leads.view']);
        $this->actingAs($leadViewer, 'admin-api');

        $this->getJson("/admin/customers/{$customer->id}/units-with-negotiator")
            ->assertForbidden();

        $ownRequester = $this->makeAdmin('own@example.com', [
            'crm.customers.view',
            'crm.customers.request-lead.own',
        ]);
        $this->actingAs($ownRequester, 'admin-api');

        $this->getJson("/admin/customers/{$customer->id}/units-with-negotiator")
            ->assertForbidden();

        $this->postJson("/admin/customers/{$customer->id}/leads", [
            'organizational_unit' => 'marketing',
            'full_name' => 'New Contact',
            'phone' => '09120000031',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ])->assertForbidden();
    }

    public function test_funnel_1_1_label_is_localized(): void
    {
        $this->assertSame('قیف ۱-۱', LeadStage::Funnel11->label());
    }
}
