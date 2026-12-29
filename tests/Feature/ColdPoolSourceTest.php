<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\Lead;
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

    public function test_rejecting_a_marketing_stage_lead_marks_cold_pool_source_marketing(): void
    {
        $actor = $this->makeSuperAdmin();
        $lead = $this->makeLead('lead', ['admin_id' => $actor->id]);
        $reason = $this->makeReason();

        $this->actingAs($actor, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/reject", [
                'rejection_reason_id' => $reason->id,
            ])
            ->assertNoContent();

        $lead->refresh();
        $this->assertSame('cold_pool', $lead->stage?->value);
        $this->assertSame('marketing', $lead->cold_pool_source);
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
}
