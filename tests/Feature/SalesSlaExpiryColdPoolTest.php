<?php

namespace Tests\Feature;

use App\Actions\Crm\SlaLeadAction;
use App\Enums\InvoiceStatus;
use App\Models\Admin;
use App\Models\CrmSlaStage;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\RejectionReason;
use App\Models\SalesMeeting;
use App\Models\User;
use App\Support\NotificationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SalesSlaExpiryColdPoolTest extends TestCase
{
    use RefreshDatabase;

    protected function makeSuperAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'super'.Str::random(6).'@example.com',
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

    protected function makeNegotiatorAssignment(Lead $lead, Admin $negotiator, string $stage, array $overrides = []): LeadAssignment
    {
        return LeadAssignment::create(array_merge([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $negotiator->id,
            'role' => 'negotiator',
            'stage' => $stage,
            'assigned_at' => now()->subDays(2),
            'deadline' => now()->subHour(),
            'sla_minutes' => 24 * 60,
        ], $overrides));
    }

    protected function makePreInvoice(Lead $lead, array $overrides = []): Invoice
    {
        return Invoice::create(array_merge([
            'lead_id' => $lead->id,
            'pre_invoice_code' => $lead->lead_code ?? '12345',
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => 'marketing',
            'status' => InvoiceStatus::PreInvoice->value,
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'online',
            'payment_mode' => 'full',
            'total' => 1000000,
        ], $overrides));
    }

    public function test_negotiator_sla_expiry_in_funnel_3_moves_lead_to_sales_cold_pool(): void
    {
        app(NotificationSettings::class)->update('lead_sla_breached', true);

        $negotiator = $this->makeAdminWith('sales.leads.negotiate');
        $salesManager = $this->makeAdminWith('sales.leads.super-negotiator');
        $lead = $this->makeLead('funnel_3', ['admin_id' => $negotiator->id]);
        $assignment = $this->makeNegotiatorAssignment($lead, $negotiator, 'funnel_3');

        $moved = (new SlaLeadAction)->execute();

        $this->assertSame(1, $moved);

        $lead->refresh();
        $this->assertSame('cold_pool', $lead->stage?->value);
        $this->assertSame('sales', $lead->cold_pool_source);
        $this->assertNull($lead->admin_id);
        $this->assertNull($lead->sla_expired_at);
        $this->assertNotNull($lead->entered_stage_at);

        $assignment->refresh();
        $this->assertNotNull($assignment->released_at);
        $this->assertSame('sla', $assignment->released_reason);

        $this->assertTrue(
            $lead->notes()
                ->where('side', 'sale')
                ->where('stage', 'funnel_3')
                ->where('body', 'like', '%استخر سرد فروش%')
                ->exists()
        );

        $this->assertSame(
            'lead_sla_breached',
            $salesManager->notifications()->firstOrFail()->data['context']['key']
        );
        $this->assertSame(
            'lead_sla_breached',
            $negotiator->notifications()->firstOrFail()->data['context']['key']
        );
    }

    public function test_negotiator_sla_expiry_in_funnel_4_auto_cancels_pre_invoice_and_moves_to_sales_cold_pool(): void
    {
        $negotiator = $this->makeAdminWith('sales.leads.negotiate');
        $lead = $this->makeLead('funnel_4', ['admin_id' => $negotiator->id]);
        $assignment = $this->makeNegotiatorAssignment($lead, $negotiator, 'funnel_4');
        $invoice = $this->makePreInvoice($lead);

        $moved = (new SlaLeadAction)->execute();

        $this->assertSame(1, $moved);

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Cancelled, $invoice->status);
        $this->assertSame('انقضای مهلت SLA', $invoice->rejection_reason_title);

        $this->assertDatabaseHas('invoice_cancellation_requests', [
            'invoice_id' => $invoice->id,
            'status' => 'approved',
            'cancellation_penalty' => 0,
            'rejection_reason_title' => 'انقضای مهلت SLA',
        ]);

        $lead->refresh();
        $this->assertSame('cold_pool', $lead->stage?->value);
        $this->assertSame('sales', $lead->cold_pool_source);
        $this->assertNull($lead->admin_id);
        $this->assertNull($lead->sla_expired_at);

        $assignment->refresh();
        $this->assertSame('funnel_4', $assignment->stage);
        $this->assertSame('sla', $assignment->released_reason);

        $this->assertTrue(
            $lead->notes()
                ->where('side', 'sale')
                ->where('stage', 'funnel_4')
                ->where('body', 'like', '%استخر سرد فروش%')
                ->exists()
        );
    }

    public function test_negotiator_sla_expiry_is_blocked_by_pending_payment_and_retries_after_resolution(): void
    {
        app(NotificationSettings::class)->update('lead_sla_breached', true);

        $negotiator = $this->makeAdminWith('sales.leads.negotiate');
        $salesManager = $this->makeAdminWith('sales.leads.super-negotiator');
        $lead = $this->makeLead('funnel_4', ['admin_id' => $negotiator->id]);
        $assignment = $this->makeNegotiatorAssignment($lead, $negotiator, 'funnel_4');
        $invoice = $this->makePreInvoice($lead);

        $payment = InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'role' => 'settlement',
            'method' => 'bank_transfer',
            'amount' => 1000000,
            'status' => 'pending',
            'source' => 'manual',
        ]);

        $this->assertSame(0, (new SlaLeadAction)->execute());

        $lead->refresh();
        $this->assertSame('funnel_4', $lead->stage?->value);
        $this->assertNotNull($lead->sla_expired_at);
        $this->assertSame(InvoiceStatus::PreInvoice, $invoice->fresh()->status);
        $this->assertNull($assignment->fresh()->released_at);

        $this->assertSame(1, $lead->notes()->where('side', 'sale')->count());
        $this->assertSame(1, $salesManager->notifications()->count());

        // sady: اجرای دوباره در حالی که مانع باقی است یادداشت/اعلان تکراری نمی‌سازد
        $this->assertSame(0, (new SlaLeadAction)->execute());
        $this->assertSame(1, $lead->notes()->where('side', 'sale')->count());
        $this->assertSame(1, $salesManager->notifications()->count());

        // sady: پس از رفع مانع، اجرای بعدی انتقال و لغو خودکار را کامل می‌کند
        $payment->update(['status' => 'paid']);

        $this->assertSame(1, (new SlaLeadAction)->execute());

        $lead->refresh();
        $this->assertSame('cold_pool', $lead->stage?->value);
        $this->assertSame('sales', $lead->cold_pool_source);
        $this->assertNull($lead->sla_expired_at);
        $this->assertSame(InvoiceStatus::Cancelled, $invoice->fresh()->status);
        $this->assertSame('sla', $assignment->fresh()->released_reason);
    }

    public function test_assign_sales_specialist_returns_to_funnel_3_resets_timer_and_notifies_negotiator(): void
    {
        app(NotificationSettings::class)->update('lead_assigned', true);

        CrmSlaStage::firstOrCreate(
            ['key' => 'funnel_3'],
            ['name' => 'قیف ۳', 'deadline_hours' => 24, 'warning_percent' => 75],
        );

        $salesManager = $this->makeAdminWith('sales.leads.super-negotiator');
        $oldNegotiator = $this->makeAdminWith('sales.leads.negotiate');
        $newNegotiator = $this->makeAdminWith('sales.leads.negotiate');

        $lead = $this->makeLead('cold_pool', [
            'cold_pool_source' => 'sales',
            'sla_expired_at' => now(),
        ]);

        $this->makeNegotiatorAssignment($lead, $oldNegotiator, 'funnel_3', [
            'released_at' => now(),
            'released_reason' => 'sla',
        ]);

        SalesMeeting::create([
            'lead_id' => $lead->id,
            'expert_id' => $oldNegotiator->id,
            'route' => 'showroom',
            'status' => 'completed',
            'completion_percent' => 100,
        ]);

        $this->actingAs($salesManager, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/assign-sales-specialist", [
                'assigned_admin_id' => $newNegotiator->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_3')
            ->assertJsonPath('data.admin_id', $newNegotiator->id)
            ->assertJsonPath('data.cold_pool_source', null)
            ->assertJsonPath('data.sla_expired', false);

        $lead->refresh();
        $this->assertSame('funnel_3', $lead->stage?->value);
        $this->assertNull($lead->sla_expired_at);

        $assignment = LeadAssignment::query()
            ->where('lead_id', $lead->id)
            ->whereNull('released_at')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($newNegotiator->id, $assignment->admin_id);
        $this->assertSame('funnel_3', $assignment->stage);
        $this->assertNotNull($assignment->deadline);
        $this->assertTrue($assignment->deadline->isFuture());

        $this->assertTrue(
            $lead->notes()
                ->where('side', 'sale')
                ->where('stage', 'funnel_3')
                ->where('body', 'like', '%قیف ۳%')
                ->exists()
        );

        $this->assertSame(
            'lead_assigned',
            $newNegotiator->notifications()->firstOrFail()->data['context']['key']
        );
    }

    public function test_sales_manager_can_send_sales_cold_lead_to_returnable_death_pool_with_note(): void
    {
        $salesManager = $this->makeAdminWith('sales.leads.super-negotiator');
        $negotiator = $this->makeAdminWith('sales.leads.negotiate');
        $lead = $this->makeLead('cold_pool', ['cold_pool_source' => 'sales']);

        $this->actingAs($negotiator, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/send-to-death-pool")
            ->assertForbidden();

        $this->actingAs($salesManager, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/send-to-death-pool")
            ->assertOk()
            ->assertJsonPath('data.stage', 'death_pool')
            ->assertJsonPath('data.death_pool_permanent', false)
            ->assertJsonPath('data.cold_pool_source', 'sales');

        $this->assertTrue(
            $lead->notes()
                ->where('side', 'sale')
                ->where('stage', 'cold_pool')
                ->where('body', 'like', '%استخر خاموش%')
                ->exists()
        );

        // sady: بازگشت به کولد، منبع sales را حفظ می‌کند
        $deathManager = $this->makeAdminWith('marketing.leads.death-pool.manage');
        $this->actingAs($deathManager, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/return-to-cold-pool")
            ->assertOk()
            ->assertJsonPath('data.stage', 'cold_pool')
            ->assertJsonPath('data.cold_pool_source', 'sales');
    }

    public function test_sales_write_endpoints_are_blocked_for_expired_or_cold_leads(): void
    {
        $negotiator = $this->makeAdminWith('sales.leads.negotiate');
        $reason = RejectionReason::create([
            'context' => 'pre_invoice',
            'title' => 'انصراف',
            'is_active' => true,
        ]);

        $expiredLead = $this->makeLead('funnel_3', [
            'admin_id' => $negotiator->id,
            'sla_expired_at' => now(),
        ]);

        $this->actingAs($negotiator, 'admin-api')
            ->postJson("/admin/sales/leads/{$expiredLead->id}/final-info", [
                'total_budget' => 1000,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('lead');

        $this->actingAs($negotiator, 'admin-api')
            ->postJson("/admin/leads/{$expiredLead->id}/items", [
                'type' => 'custom_product',
                'custom_name' => 'Test',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('lead');

        // sady: یادداشت‌گذاری روی لید منقضی همچنان مجاز است
        $this->actingAs($negotiator, 'admin-api')
            ->postJson("/admin/leads/{$expiredLead->id}/notes", [
                'body' => 'پیگیری شد',
            ])
            ->assertSuccessful();

        $coldLead = $this->makeLead('cold_pool', ['cold_pool_source' => 'sales']);
        $invoice = $this->makePreInvoice($coldLead);

        $this->actingAs($this->makeSuperAdmin(), 'admin-api')
            ->postJson("/admin/pre-invoices/{$invoice->id}/cancel", [
                'rejection_reason_id' => $reason->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('lead');
    }

    public function test_sales_meetings_expired_filter_and_stats_include_sales_sla_cold_leads(): void
    {
        $negotiator = $this->makeAdminWith('sales.leads.negotiate');
        $lead = $this->makeLead('cold_pool', [
            'cold_pool_source' => 'sales',
            'admin_id' => null,
        ]);

        $this->makeNegotiatorAssignment($lead, $negotiator, 'funnel_3', [
            'released_at' => now(),
            'released_reason' => 'sla',
        ]);

        $meeting = SalesMeeting::create([
            'lead_id' => $lead->id,
            'expert_id' => $negotiator->id,
            'route' => 'showroom',
            'status' => 'completed',
            'completion_percent' => 100,
        ]);

        $this->actingAs($negotiator, 'admin-api')
            ->getJson('/admin/sales-meetings/my?expired=1')
            ->assertOk()
            ->assertJsonPath('data.0.id', $meeting->id)
            ->assertJsonPath('data.0.lead.sla_expired', true);

        $this->actingAs($negotiator, 'admin-api')
            ->getJson('/admin/sales-meetings/stats')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.expired', 1)
            ->assertJsonPath('data.completed', 0);
    }

    public function test_lead_resource_marks_sla_expired_for_sales_sla_cold_lead(): void
    {
        $salesManager = $this->makeAdminWith('sales.leads.super-negotiator');
        $negotiator = $this->makeAdminWith('sales.leads.negotiate');
        $lead = $this->makeLead('cold_pool', ['cold_pool_source' => 'sales']);

        $this->makeNegotiatorAssignment($lead, $negotiator, 'funnel_3', [
            'released_at' => now(),
            'released_reason' => 'sla',
        ]);

        $this->actingAs($salesManager, 'admin-api')
            ->getJson("/admin/leads/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.sla_expired', true)
            ->assertJsonPath('data.sla_released_reason', 'sla')
            ->assertJsonPath('data.stage', 'cold_pool')
            ->assertJsonPath('data.cold_pool_source', 'sales');
    }
}
