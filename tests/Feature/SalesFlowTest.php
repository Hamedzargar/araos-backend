<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Bundle;
use App\Models\InputSource;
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
        $source = InputSource::firstOrCreate(['name' => 'Test Source'], ['is_active' => true]);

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

    public function test_finalize_completes_the_meeting_without_issuing_the_code(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');

        $bundle = Bundle::create(['name' => 'Bundle', 'slug' => 'bundle-'.Str::random(5)]);

        $lead = $this->createLead();
        $lead->update([
            'stage' => 'funnel_3',
            'pool' => 'first_pool',
            'connection_type' => 'showroom',
            'admin_id' => $admin->id,
            'total_budget' => 5000000,
            'purchase_volume' => 100,
        ]);
        $lead->items()->create(['type' => 'bundle', 'bundle_id' => $bundle->id, 'quantity' => 1]);

        $meeting = SalesMeeting::create(['lead_id' => $lead->id, 'expert_id' => $admin->id, 'status' => 'scheduled']);

        $this->getJson('/admin/sales-meetings/stats')
            ->assertOk()
            ->assertJsonPath('data.scheduled', 1);

        // funnel_3: finalize completes the meeting and keeps the lead in funnel_3;
        // lead_code is issued only by an advance carrying purchase fields.
        $this->postJson("/admin/sales/leads/{$lead->id}/finalize")
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_3')
            ->assertJsonPath('data.lead_code', null);

        $this->assertNull($lead->fresh()->lead_code);

        $this->assertDatabaseHas('sales_meetings', ['id' => $meeting->id, 'status' => 'completed']);

        $noShow = SalesMeeting::create(['lead_id' => $lead->id, 'expert_id' => $admin->id, 'status' => 'scheduled']);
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

        $this->postJson("/admin/input-requests/{$lead->id}/approve", [
            'action' => 'random_pool',
            'pool' => 'third_pool',
        ])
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
        $lead->update(['stage' => 'funnel_3', 'admin_id' => null]);

        $meeting = SalesMeeting::create([
            'lead_id' => $lead->id,
            'expert_id' => null,
            'route' => 'showroom',
            'status' => 'scheduled',
        ]);

        $this->postJson('/admin/sales/request')
            ->assertOk()
            ->assertJsonPath('data.id', $lead->id)
            ->assertJsonPath('data.stage', 'funnel_3')
            ->assertJsonPath('data.admin_id', $admin->id);

        $this->assertDatabaseHas('sales_meetings', ['id' => $meeting->id, 'expert_id' => $admin->id]);

        $this->getJson('/admin/sales-meetings/my')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $meeting->id);
    }

    public function test_finalize_advances_a_fast_track_meeting_status(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');

        $bundle = Bundle::create(['name' => 'Bundle', 'slug' => 'bundle-'.Str::random(5)]);

        $lead = $this->createLead();
        $lead->update([
            'stage' => 'funnel_3',
            'pool' => 'first_pool',
            'connection_type' => 'fast_track',
            'admin_id' => $admin->id,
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
            ->assertJsonPath('data.stage', 'funnel_3');

        $this->assertNull($lead->fresh()->lead_code);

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

    public function test_superadmin_must_be_assigned_to_complete_meeting(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');

        $lead = $this->createLead();
        $lead->update([
            'stage' => 'funnel_3',
            'connection_type' => 'showroom',
            'admin_id' => null,
        ]);

        $meeting = SalesMeeting::create(['lead_id' => $lead->id, 'status' => 'scheduled']);

        $this->postJson("/admin/sales-meetings/{$meeting->id}/no-show", ['who' => 'customer'])->assertForbidden();
        $this->postJson("/admin/sales/leads/{$lead->id}/finalize")->assertForbidden();

        $this->postJson("/admin/sales-meetings/{$meeting->id}/take")->assertOk();

        $this->postJson("/admin/sales-meetings/{$meeting->id}/no-show", ['who' => 'customer'])->assertNoContent();
    }

    public function test_sales_request_brief_returns_showroom_brief(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->createLead();
        $lead->update(['stage' => 'funnel_3', 'connection_type' => 'showroom']);

        SalesMeeting::create([
            'lead_id' => $lead->id,
            'route' => 'showroom',
            'date' => '1405/08/01',
            'time' => '10:00',
            'status' => 'scheduled',
        ]);

        $this->getJson('/admin/sales/request/brief')
            ->assertOk()
            ->assertJsonPath('data.lead_id', $lead->id)
            ->assertJsonPath('data.brief.type', 'showroom')
            ->assertJsonPath('data.brief.date', '1405/08/01')
            ->assertJsonPath('data.brief.time', '10:00')
            ->assertJsonPath('data.brief.address', null)
            ->assertJsonPath('data.brief.text', 'این یک جلسه شوروم در تاریخ 1405/08/01 ساعت 10:00 است.');
    }

    public function test_sales_request_brief_returns_customer_site_brief_with_address(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->createLead();
        $lead->update([
            'stage' => 'funnel_3',
            'connection_type' => 'customer_site',
            'customer_site_address' => 'تهران، خیابان ولیعصر',
        ]);

        SalesMeeting::create([
            'lead_id' => $lead->id,
            'route' => 'customer_site',
            'date' => '1405/08/02',
            'time' => '11:30',
            'status' => 'scheduled',
        ]);

        $this->getJson('/admin/sales/request/brief')
            ->assertOk()
            ->assertJsonPath('data.brief.type', 'customer_site')
            ->assertJsonPath('data.brief.address', 'تهران، خیابان ولیعصر')
            ->assertJsonPath('data.brief.text', 'این یک بازدید از محل مشتری در تاریخ 1405/08/02 ساعت 11:30 به آدرس تهران، خیابان ولیعصر است.');
    }

    public function test_sales_request_brief_returns_fast_track_brief(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->createLead();
        $lead->update(['stage' => 'funnel_3', 'connection_type' => 'fast_track']);

        SalesMeeting::create([
            'lead_id' => $lead->id,
            'route' => 'fast_track',
            'status' => 'scheduled',
        ]);

        $this->getJson('/admin/sales/request/brief')
            ->assertOk()
            ->assertJsonPath('data.brief.type', 'fast_track')
            ->assertJsonPath('data.brief.text', 'این یک مشتری فست‌ترک است.');
    }

    public function test_fast_track_scheduled_meetings_are_excluded_from_waiting_for_meeting(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');

        $lead = $this->createLead();
        $lead->update(['stage' => 'funnel_3', 'connection_type' => 'fast_track']);

        SalesMeeting::create([
            'lead_id' => $lead->id,
            'expert_id' => $admin->id,
            'route' => 'fast_track',
            'status' => 'scheduled',
        ]);

        $this->getJson('/admin/sales-meetings/stats')
            ->assertOk()
            ->assertJsonPath('data.scheduled', 0)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.funnel_3', 1);

        $this->getJson('/admin/sales-meetings?status=scheduled')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/admin/sales-meetings')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_sales_request_accepts_previewed_lead_id(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');

        $lead = $this->createLead();
        $lead->update(['stage' => 'funnel_3', 'connection_type' => 'showroom']);

        $preview = $this->getJson('/admin/sales/request/brief')->assertOk()->json('data');

        $this->postJson('/admin/sales/request', ['lead_id' => $preview['lead_id']])
            ->assertOk()
            ->assertJsonPath('data.id', $lead->id)
            ->assertJsonPath('data.admin_id', $admin->id);

        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'admin_id' => $admin->id]);

        $this->postJson('/admin/sales/request', ['lead_id' => $lead->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('lead_id');
    }

    public function test_sales_request_brief_returns_404_when_no_leads(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->getJson('/admin/sales/request/brief')
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'no_leads');
    }
}
