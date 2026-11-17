<?php

namespace Tests\Feature;

use App\Actions\Crm\SlaLeadAction;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Lead;
use App\Models\RejectionReason;
use App\Models\ShowroomSlot;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeadTest extends TestCase
{
    use DatabaseTruncation;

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

    protected function createLead(array $overrides = []): Lead
    {
        $this->postJson('/admin/leads', array_merge([
            'full_name' => 'علی رضایی',
            'organization_name' => 'شرکت '.Str::random(5),
            'phone' => '0912'.random_int(1000000, 9999999),
            'industry' => 'it_tech',
            'organizational_unit' => 'marketing_pr',
            'organizational_position' => 'manager',
        ], $overrides))->assertOk();

        return Lead::latest('id')->firstOrFail();
    }

    protected function makeLead(string $stage, array $overrides = []): Lead
    {
        return Lead::create(array_merge([
            'stage' => $stage,
            'pool' => in_array($stage, ['lead', 'cold_pool', 'death_pool', 'pre_invoice', 'invoiced'], true) ? null : 'second_pool',
        ], $overrides));
    }

    protected function makeReason(): RejectionReason
    {
        return RejectionReason::create(['context' => 'lead', 'title' => 'دلیل تست', 'is_active' => true]);
    }

    public function test_lead_create_scores_and_links_customer(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/leads', [
            'full_name' => 'علی رضایی',
            'organization_name' => 'شرکت الف',
            'phone' => '09120000000',
            'industry' => 'it_tech',
            'organizational_unit' => 'marketing_pr',
            'organizational_position' => 'manager',
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'lead')
            ->assertJsonPath('data.pool', null)
            // 2*6 + 1*10 + 2*10 = 42
            ->assertJsonPath('data.score', 42)
            ->assertJsonPath('data.customer.legal_name', 'شرکت الف');

        $lead = Lead::firstOrFail();
        $this->assertNotNull($lead->deadline);
        $this->assertNotNull($lead->customer_id);
        $this->assertDatabaseHas('customers', ['legal_name' => 'شرکت الف']);
        $this->assertDatabaseHas('users', ['phone_number' => '09120000000']);
        $this->assertDatabaseHas('customer_user', ['customer_id' => $lead->customer_id]);
    }

    public function test_qualification_lists_only_accepted_customers_and_approve_assigns_pool(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->createLead(['organization_name' => 'شرکت تأییدشده']);

        // Not accepted -> not listed.
        $this->getJson('/admin/input-requests')->assertOk()->assertJsonCount(0, 'data');

        $lead->customer->update(['is_verified' => true]);

        $this->getJson('/admin/input-requests')
            ->assertOk()
            ->assertJsonPath('data.0.id', $lead->id)
            ->assertJsonPath('data.0.status', 'pending_approval');

        $this->postJson("/admin/input-requests/{$lead->id}/approve", ['pool' => 'second_pool'])
            ->assertOk()
            ->assertJsonPath('data.stage', 'base_pool')
            ->assertJsonPath('data.pool', 'second_pool');
    }

    public function test_qualification_reject_moves_to_death_pool(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->createLead();
        $reason = $this->makeReason();

        $this->postJson("/admin/input-requests/{$lead->id}/reject", [
            'rejection_reason_id' => $reason->id,
        ])->assertNoContent();

        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'stage' => 'death_pool']);
    }

    public function test_request_lead_assigns_a_base_pool_lead_to_admin(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('base_pool');

        $this->postJson('/admin/leads/request')
            ->assertOk()
            ->assertJsonPath('data.id', $lead->id)
            ->assertJsonPath('data.stage', 'assigned_to_admin')
            ->assertJsonPath('data.admin_id', $admin->id);
    }

    public function test_return_to_pool_and_complete(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $assigned = $this->makeLead('assigned_to_admin', ['admin_id' => $this->makeAdmin('b@example.com')->id]);
        $this->postJson("/admin/leads/{$assigned->id}/return-to-pool")
            ->assertOk()
            ->assertJsonPath('data.stage', 'base_pool');
        $this->assertDatabaseHas('leads', ['id' => $assigned->id, 'admin_id' => null]);

        $assigned2 = $this->makeLead('assigned_to_admin');

        // Partial payloads are accepted; the interaction type falls back to customer_site.
        $this->postJson("/admin/leads/{$assigned2->id}/complete", [
            'order_size' => 'large',
            'purchase_intent' => 'approved_budget_defined_time',
        ])->assertOk()->assertJsonPath('data.stage', 'reached_to_sale');

        // Showroom requires a slot.
        $this->postJson("/admin/leads/{$assigned2->id}/complete", [
            'order_size' => 'large',
            'purchase_intent' => 'approved_budget_defined_time',
            'preferred_interaction_type' => 'showroom',
        ])->assertStatus(422)->assertJsonValidationErrors('showroom_slot_id');

        $slot = ShowroomSlot::create(['date' => '1405/02/01', 'start_time' => '09:00', 'end_time' => '10:00', 'status' => 'available']);

        $this->postJson("/admin/leads/{$assigned2->id}/complete", [
            'order_size' => 'large',
            'purchase_intent' => 'approved_budget_defined_time',
            'preferred_interaction_type' => 'showroom',
            'showroom_slot_id' => $slot->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'reached_to_sale');

        $this->assertDatabaseHas('showroom_slots', ['id' => $slot->id, 'status' => 'reserved']);
        $this->assertDatabaseHas('sales_meetings', ['lead_id' => $assigned2->id, 'route' => 'showroom']);
    }

    public function test_schedule_invoice_and_reject_revive(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $slot = ShowroomSlot::create([
            'date' => '1405/01/01', 'start_time' => '09:00', 'end_time' => '10:00', 'status' => 'available',
        ]);
        $lead = $this->makeLead('reached_to_sale');

        $this->postJson("/admin/leads/{$lead->id}/schedule", ['showroom_slot_id' => $slot->id])
            ->assertOk()
            ->assertJsonPath('data.stage', 'reached_to_sale');
        $this->assertDatabaseHas('showroom_slots', ['id' => $slot->id, 'status' => 'reserved']);

        $this->postJson("/admin/leads/{$lead->id}/invoice")
            ->assertOk()
            ->assertJsonPath('data.stage', 'pre_invoice');
        $this->assertNotNull($lead->fresh()->pre_invoice_code);

        $reason = $this->makeReason();
        $rejectable = $this->makeLead('assigned_to_admin');
        $this->postJson("/admin/leads/{$rejectable->id}/reject", ['rejection_reason_id' => $reason->id])->assertNoContent();
        $this->assertDatabaseHas('leads', ['id' => $rejectable->id, 'stage' => 'cold_pool']);

        $this->postJson("/admin/leads/{$rejectable->id}/revive", ['contact_result' => 'پاسخ داد'])
            ->assertOk()
            ->assertJsonPath('data.stage', 'base_pool');
    }

    public function test_switching_interaction_type_releases_the_showroom_slot(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $slot = ShowroomSlot::create(['date' => '1405/02/01', 'start_time' => '09:00', 'end_time' => '10:00', 'status' => 'available']);
        $lead = $this->makeLead('reached_to_sale');

        $this->postJson("/admin/leads/{$lead->id}/schedule", [
            'preferred_interaction_type' => 'showroom',
            'showroom_slot_id' => $slot->id,
        ])->assertOk()->assertJsonPath('data.showroom_slot_id', $slot->id);

        $this->assertDatabaseHas('showroom_slots', ['id' => $slot->id, 'status' => 'reserved']);
        $this->assertDatabaseHas('sales_meetings', ['lead_id' => $lead->id, 'route' => 'showroom']);

        $this->postJson("/admin/leads/{$lead->id}/schedule", [
            'preferred_interaction_type' => 'customer_site',
            'suggested_date' => '1405/02/05',
            'suggested_time' => '11:00',
            'customer_address' => 'خیابان آزادی',
        ])->assertOk()->assertJsonPath('data.showroom_slot_id', null);

        $this->assertDatabaseHas('showroom_slots', ['id' => $slot->id, 'status' => 'available']);
        $this->assertDatabaseMissing('sales_meetings', ['lead_id' => $lead->id, 'route' => 'showroom']);
        $this->assertDatabaseHas('sales_meetings', ['lead_id' => $lead->id, 'route' => 'customer_site', 'date' => '1405/02/05', 'time' => '11:00']);
    }

    public function test_rescheduling_showroom_releases_the_previous_slot(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $first = ShowroomSlot::create(['date' => '1405/02/04', 'start_time' => '09:00', 'end_time' => '10:00', 'status' => 'available']);
        $second = ShowroomSlot::create(['date' => '1405/02/04', 'start_time' => '10:00', 'end_time' => '11:00', 'status' => 'available']);
        $lead = $this->makeLead('reached_to_sale');

        $this->postJson("/admin/leads/{$lead->id}/schedule", [
            'preferred_interaction_type' => 'showroom',
            'showroom_slot_id' => $first->id,
        ])->assertOk();

        $this->postJson("/admin/leads/{$lead->id}/schedule", [
            'preferred_interaction_type' => 'showroom',
            'showroom_slot_id' => $second->id,
        ])->assertOk()->assertJsonPath('data.showroom_slot_id', $second->id);

        $this->assertDatabaseHas('showroom_slots', ['id' => $first->id, 'status' => 'available']);
        $this->assertDatabaseHas('showroom_slots', ['id' => $second->id, 'status' => 'reserved']);
    }

    public function test_cannot_book_a_slot_that_is_not_available(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $blocked = ShowroomSlot::create(['date' => '1405/02/02', 'start_time' => '09:00', 'end_time' => '10:00', 'status' => 'blocked']);
        $lead = $this->makeLead('reached_to_sale');

        $this->postJson("/admin/leads/{$lead->id}/schedule", [
            'preferred_interaction_type' => 'showroom',
            'showroom_slot_id' => $blocked->id,
        ])->assertStatus(422)->assertJsonValidationErrors('showroom_slot_id');

        $slot = ShowroomSlot::create(['date' => '1405/02/03', 'start_time' => '09:00', 'end_time' => '10:00', 'status' => 'available']);

        $leadA = $this->makeLead('reached_to_sale');
        $this->postJson("/admin/leads/{$leadA->id}/schedule", [
            'preferred_interaction_type' => 'showroom',
            'showroom_slot_id' => $slot->id,
        ])->assertOk();

        $leadB = $this->makeLead('reached_to_sale');
        $this->postJson("/admin/leads/{$leadB->id}/schedule", [
            'preferred_interaction_type' => 'showroom',
            'showroom_slot_id' => $slot->id,
        ])->assertStatus(422)->assertJsonValidationErrors('showroom_slot_id');
    }

    public function test_sla_auto_moves(): void
    {
        $past = now()->subHour();

        $assigned = $this->makeLead('assigned_to_admin', ['admin_id' => $this->makeAdmin('c@example.com')->id, 'deadline' => $past]);
        $saleAssigned = $this->makeLead('sale_assigned', ['deadline' => $past]);
        $manager = $this->makeLead('sale_manager', ['deadline' => $past]);

        $moved = (new SlaLeadAction)->execute();

        $this->assertSame(3, $moved);
        $this->assertSame('base_pool', $assigned->fresh()->stage->value);
        $this->assertNull($assigned->fresh()->admin_id);
        $this->assertSame('sale_manager', $saleAssigned->fresh()->stage->value);
        $this->assertSame('cold_pool', $manager->fresh()->stage->value);
    }

    public function test_stats_notes_and_rejection_reasons(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('base_pool');
        $this->makeReason();

        $this->getJson('/admin/leads/stats')
            ->assertOk()
            ->assertJsonPath('data.base_pool', 1)
            ->assertJsonPath('data.total', 1);

        $this->getJson('/admin/leads/pool-stats?pool=pool')
            ->assertOk()
            ->assertJsonStructure(['data' => ['total', 'negotiation', 'revivable', 'follow_up_this_week', 'refollowable', 'correctable', 'duplicate']]);

        $this->postJson("/admin/leads/{$lead->id}/notes", ['body' => 'یادداشت'])->assertOk();
        $this->getJson("/admin/leads/{$lead->id}/notes")->assertOk()->assertJsonPath('data.0.body', 'یادداشت');

        $this->getJson('/admin/lead-rejection-reasons')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_my_leads_only_returns_leads_assigned_to_me(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');
        $other = $this->makeAdmin('other@example.com');

        $mine = $this->makeLead('assigned_to_admin', ['admin_id' => $admin->id]);
        $this->makeLead('assigned_to_admin', ['admin_id' => $other->id]);
        $this->makeLead('base_pool');

        $this->getJson('/admin/leads/my')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id);

        // Same filters as the index.
        $this->getJson('/admin/leads/my?stage=base_pool')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_my_leads_excludes_leads_sent_to_sale(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');

        $assigned = $this->makeLead('assigned_to_admin', ['admin_id' => $admin->id]);
        $this->makeLead('reached_to_sale', ['admin_id' => $admin->id]);
        $this->makeLead('sale_assigned', ['admin_id' => $admin->id]);

        $this->getJson('/admin/leads/my')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $assigned->id);
    }

    public function test_completing_a_lead_clears_marketing_ownership(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('assigned_to_admin', ['admin_id' => $admin->id]);

        $this->postJson("/admin/leads/{$lead->id}/complete", [
            'order_size' => 'large',
            'purchase_intent' => 'approved_budget_defined_time',
            'preferred_interaction_type' => 'customer_site',
        ])->assertOk()->assertJsonPath('data.stage', 'reached_to_sale');

        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'stage' => 'reached_to_sale', 'admin_id' => null]);
    }

    public function test_sales_request_assigns_a_reached_to_sale_lead(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead('reached_to_sale');
        $this->makeLead('assigned_to_admin', ['admin_id' => $this->makeAdmin('b@example.com')->id]);

        $this->postJson('/admin/sales/request')
            ->assertOk()
            ->assertJsonPath('data.id', $lead->id)
            ->assertJsonPath('data.stage', 'sale_assigned')
            ->assertJsonPath('data.admin_id', $admin->id);

        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'stage' => 'sale_assigned', 'admin_id' => $admin->id]);
    }

    public function test_sales_final_info_can_be_set_on_a_sale_stage_lead(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('reached_to_sale');

        $this->postJson("/admin/sales/leads/{$lead->id}/final-info", [
            'total_budget' => 5000000,
            'purchase_volume' => 120,
        ])->assertOk();

        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'total_budget' => 5000000, 'purchase_volume' => 120]);
    }

    public function test_sales_final_info_is_rejected_outside_sale_stages(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('assigned_to_admin');

        $this->postJson("/admin/sales/leads/{$lead->id}/final-info", [
            'total_budget' => 5000000,
        ])->assertStatus(422)->assertJsonValidationErrors('lead');
    }

    public function test_sales_products_can_be_set_on_a_sale_stage_lead(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $bundle = Bundle::create(['name' => 'Bundle', 'slug' => 'bundle-'.Str::random(5)]);
        $lead = $this->makeLead('reached_to_sale');

        $this->postJson("/admin/sales/leads/{$lead->id}/products", [
            'requested_products' => [
                ['bundle_id' => $bundle->id, 'quantity' => 2],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('lead_bundles', ['lead_id' => $lead->id, 'bundle_id' => $bundle->id, 'quantity' => 2]);
    }

    public function test_sales_products_are_rejected_outside_sale_stages(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $bundle = Bundle::create(['name' => 'Bundle', 'slug' => 'bundle-'.Str::random(5)]);
        $lead = $this->makeLead('assigned_to_admin');

        $this->postJson("/admin/sales/leads/{$lead->id}/products", [
            'requested_products' => [['bundle_id' => $bundle->id, 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('lead');
    }

    public function test_finalize_requires_budget_volume_and_products(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('reached_to_sale');

        $this->postJson("/admin/sales/leads/{$lead->id}/finalize")
            ->assertStatus(422)
            ->assertJsonValidationErrors('total_budget');
    }

    public function test_sales_reject_sends_lead_to_cold_pool(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('reached_to_sale');
        $reason = $this->makeReason();

        $this->postJson("/admin/sales/leads/{$lead->id}/reject", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'رد فروش',
        ])->assertNoContent();

        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'stage' => 'cold_pool',
            'rejection_reason_id' => $reason->id,
        ]);
    }

    public function test_sales_reject_is_rejected_outside_sale_stages(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('assigned_to_admin');
        $reason = $this->makeReason();

        $this->postJson("/admin/sales/leads/{$lead->id}/reject", [
            'rejection_reason_id' => $reason->id,
        ])->assertStatus(422)->assertJsonValidationErrors('lead');
    }
}
