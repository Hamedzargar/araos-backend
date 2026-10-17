<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Lead;
use App\Models\RejectionReason;
use App\Models\SalesMeeting;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SalesFlowTest extends TestCase
{
    use DatabaseMigrations;

    protected function makeAdmin(string $email = 'actor@example.com'): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Actor',
            'last_name' => 'Admin',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function createLead(): Lead
    {
        $this->postJson('/admin/leads', [
            'full_name' => 'علی رضایی',
            'organization_name' => 'شرکت '.Str::random(5),
            'phone' => '0912'.random_int(1000000, 9999999),
        ])->assertOk();

        return Lead::latest('id')->firstOrFail();
    }

    public function test_finalize_records_visit_and_advances_the_lead_one_step(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $bundle = Bundle::create(['name' => 'Bundle', 'slug' => 'bundle-'.Str::random(5)]);

        $lead = $this->createLead();
        $lead->update([
            'stage' => 'showroom_meeting',
            'pool' => 'first_pool',
            'preferred_interaction_type' => 'showroom',
            'total_budget' => 5000000,
            'purchase_volume' => 100,
        ]);
        $lead->bundles()->create(['bundle_id' => $bundle->id, 'quantity' => 1]);

        $meeting = SalesMeeting::create(['lead_id' => $lead->id, 'status' => 'pending_decision']);

        $this->getJson('/admin/sales-meetings/stats')
            ->assertOk()
            ->assertJsonPath('data.pending_decision', 1);

        // showroom_meeting -> sale_manager; the meeting steps to pre_invoice.
        // Only one step each, so no pre-invoice code yet.
        $this->postJson("/admin/sales/leads/{$lead->id}/finalize")
            ->assertOk()
            ->assertJsonPath('data.stage', 'sale_manager');

        $this->assertNull($lead->fresh()->pre_invoice_code);
        $this->assertDatabaseHas('sales_meetings', ['id' => $meeting->id, 'status' => 'pre_invoice']);

        // sale_manager -> invoice; the meeting completes and the code is generated.
        $this->postJson("/admin/sales/leads/{$lead->id}/finalize")
            ->assertOk()
            ->assertJsonPath('data.stage', 'invoice');

        $this->assertNotNull($lead->fresh()->pre_invoice_code);
        $this->assertDatabaseHas('sales_meetings', ['id' => $meeting->id, 'status' => 'completed']);

        $noShow = SalesMeeting::create(['lead_id' => $lead->id, 'status' => 'pending_decision']);
        $this->postJson("/admin/sales-meetings/{$noShow->id}/no-show", ['who' => 'expert'])->assertNoContent();
        $this->assertDatabaseHas('sales_meetings', ['id' => $noShow->id, 'status' => 'expert_no_show']);
    }

    public function test_input_requests_evaluation_flow(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->createLead();
        $lead->customer->update(['is_verified' => true]);

        $this->getJson('/admin/input-requests')
            ->assertOk()
            ->assertJsonPath('data.0.id', $lead->id)
            ->assertJsonPath('data.0.status', 'pending_approval');

        $this->postJson("/admin/input-requests/{$lead->id}/approve", ['pool' => 'third_pool'])
            ->assertOk()
            ->assertJsonPath('data.stage', 'base_pool')
            ->assertJsonPath('data.pool', 'third_pool');

        $other = $this->createLead();
        $other->customer->update(['is_verified' => true]);
        $reason = RejectionReason::create(['context' => 'lead', 'title' => 'نامعتبر', 'is_active' => true]);

        $this->postJson("/admin/input-requests/{$other->id}/reject", [
            'rejection_reason_id' => $reason->id,
        ])->assertNoContent();

        $this->assertDatabaseHas('leads', ['id' => $other->id, 'stage' => 'death_pool']);
    }

    public function test_sales_request_assigns_the_lead_meeting_to_the_requesting_admin(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');

        $lead = $this->createLead();
        $lead->update(['stage' => 'reached_to_sale', 'admin_id' => null]);

        $meeting = SalesMeeting::create([
            'lead_id' => $lead->id,
            'expert_id' => null,
            'route' => 'showroom',
            'status' => 'pending_decision',
        ]);

        $this->postJson('/admin/sales/request')
            ->assertOk()
            ->assertJsonPath('data.id', $lead->id)
            ->assertJsonPath('data.admin_id', $admin->id);

        $this->assertDatabaseHas('sales_meetings', ['id' => $meeting->id, 'expert_id' => $admin->id]);

        $this->getJson('/admin/sales-meetings/my')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $meeting->id);
    }

    public function test_finalize_advances_a_fast_track_meeting_status(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $bundle = Bundle::create(['name' => 'Bundle', 'slug' => 'bundle-'.Str::random(5)]);

        $lead = $this->createLead();
        $lead->update([
            'stage' => 'sale_manager',
            'pool' => 'first_pool',
            'preferred_interaction_type' => 'fast_track',
            'total_budget' => 5000000,
            'purchase_volume' => 100,
        ]);
        $lead->bundles()->create(['bundle_id' => $bundle->id, 'quantity' => 1]);

        $meeting = SalesMeeting::create([
            'lead_id' => $lead->id,
            'route' => 'fast_track',
            'status' => 'pending_decision',
        ]);

        $this->postJson("/admin/sales/leads/{$lead->id}/finalize")
            ->assertOk()
            ->assertJsonPath('data.stage', 'invoice');

        $this->assertDatabaseHas('sales_meetings', ['id' => $meeting->id, 'status' => 'pre_invoice']);
    }

    public function test_my_meetings_only_returns_meetings_assigned_to_me(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');
        $other = $this->makeAdmin('other@example.com');

        $lead = $this->createLead();

        $mine = SalesMeeting::create(['lead_id' => $lead->id, 'expert_id' => $admin->id, 'status' => 'pending_decision']);
        SalesMeeting::create(['lead_id' => $lead->id, 'expert_id' => $other->id, 'status' => 'pending_decision']);

        $this->getJson('/admin/sales-meetings/my')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id);
    }
}
