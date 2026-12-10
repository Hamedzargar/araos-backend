<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Lead;
use App\Models\RejectionReason;
use App\Models\SalesMeeting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SalesFlowTest extends TestCase
{
    use RefreshDatabase;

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
        $source = \App\Models\InputSource::firstOrCreate(['name' => 'Test Source'], ['is_active' => true]);

        $this->postJson('/admin/leads', [
            'trade_name' => 'شرکت '.Str::random(5),
            'organizational_unit' => 'marketing',
            'full_name' => 'علی رضایی',
            'phone' => '0912'.random_int(1000000, 9999999),
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ])->assertOk();

        return Lead::latest('id')->firstOrFail();
    }

    public function test_finalize_records_visit_and_advances_the_lead_one_step(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $bundle = Bundle::create(['name' => 'Bundle', 'slug' => 'bundle-'.Str::random(5)]);

        $lead = $this->createLead();
        $lead->update([
            'stage' => 'funnel_3_1',
            'pool' => 'first_pool',
            'connection_type' => 'showroom',
            'total_budget' => 5000000,
            'purchase_volume' => 100,
        ]);
        $lead->items()->create(['type' => 'bundle', 'bundle_id' => $bundle->id, 'quantity' => 1]);

        $meeting = SalesMeeting::create(['lead_id' => $lead->id, 'status' => 'scheduled']);

        $this->getJson('/admin/sales-meetings/stats')
            ->assertOk()
            ->assertJsonPath('data.scheduled', 1);

        // funnel_3_1 -> funnel_3_2; the meeting is completed.
        $this->postJson("/admin/sales/leads/{$lead->id}/finalize")
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_3_2');

        $this->assertDatabaseHas('sales_meetings', ['id' => $meeting->id, 'status' => 'completed']);

        $noShow = SalesMeeting::create(['lead_id' => $lead->id, 'status' => 'scheduled']);
        $this->postJson("/admin/sales-meetings/{$noShow->id}/no-show", ['who' => 'expert'])->assertNoContent();
        $this->assertDatabaseHas('sales_meetings', ['id' => $noShow->id, 'status' => 'expert_no_show']);
    }

    public function test_input_requests_evaluation_flow(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->createLead();

        $this->getJson('/admin/input-requests')
            ->assertOk()
            ->assertJsonPath('data.0.id', $lead->id)
            ->assertJsonPath('data.0.status', 'pending_approval');

        $this->postJson("/admin/input-requests/{$lead->id}/approve", ['pool' => 'third_pool'])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_1_1')
            ->assertJsonPath('data.pool', 'third_pool');

        $other = $this->createLead();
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
        $lead->assignments()->whereNull('released_at')->update(['released_at' => now(), 'released_reason' => 'test']);
        $lead->update(['stage' => 'funnel_3_1', 'admin_id' => null]);

        $meeting = SalesMeeting::create([
            'lead_id' => $lead->id,
            'expert_id' => null,
            'route' => 'showroom',
            'status' => 'scheduled',
        ]);

        $this->postJson('/admin/sales/request')
            ->assertOk()
            ->assertJsonPath('data.id', $lead->id)
            ->assertJsonPath('data.stage', 'funnel_3_1')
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
            'stage' => 'funnel_3_2',
            'pool' => 'first_pool',
            'connection_type' => 'fast_track',
            'total_budget' => 5000000,
            'purchase_volume' => 100,
        ]);
        $lead->items()->create(['type' => 'bundle', 'bundle_id' => $bundle->id, 'quantity' => 1]);

        $meeting = SalesMeeting::create([
            'lead_id' => $lead->id,
            'route' => 'fast_track',
            'status' => 'scheduled',
        ]);

        $this->postJson("/admin/sales/leads/{$lead->id}/finalize")
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_4');

        $this->assertDatabaseHas('sales_meetings', ['id' => $meeting->id, 'status' => 'completed']);
    }

    public function test_my_meetings_only_returns_meetings_assigned_to_me(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');
        $other = $this->makeAdmin('other@example.com');

        $lead = $this->createLead();

        $mine = SalesMeeting::create(['lead_id' => $lead->id, 'expert_id' => $admin->id, 'status' => 'scheduled']);
        SalesMeeting::create(['lead_id' => $lead->id, 'expert_id' => $other->id, 'status' => 'scheduled']);

        $this->getJson('/admin/sales-meetings/my')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id);
    }
}
