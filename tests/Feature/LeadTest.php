<?php

namespace Tests\Feature;

use App\Actions\Crm\ResolveLeadAssignmentAction;
use App\Actions\Crm\SlaLeadAction;
use App\Enums\LeadLevel;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\City;
use App\Models\CrmSlaStage;
use App\Models\Customer;
use App\Models\InputSource;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\RejectionReason;
use App\Models\SalesMeeting;
use App\Models\ShowroomSlot;
use App\Models\State;
use App\Models\User;
use App\Support\NotificationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeadTest extends TestCase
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

    protected function createLead(array $overrides = []): Lead
    {
        $source = InputSource::firstOrCreate(
            ['name' => 'Test Source'],
            ['is_active' => true],
        );

        $this->postJson('/admin/leads', array_merge([
            'trade_name' => 'شرکت '.Str::random(5),
            'organizational_unit' => 'marketing',
            'full_name' => 'علی رضایی',
            'phone' => '0912'.random_int(1000000, 9999999),
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ], $overrides))->assertOk();

        return Lead::latest('id')->firstOrFail();
    }

    protected function makeLead(string $stage, array $overrides = []): Lead
    {
        $customer = Customer::create(['legal_name' => 'شرکت '.Str::random(6)]);
        $user = User::create([
            'first_name' => 'Test',
            'last_name' => 'User',
            'phone_number' => '09'.random_int(100000000, 999999999),
            'email' => 'test'.random_int(100000, 999999).'@example.com',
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
            'pool' => in_array($stage, ['lead', 'cold_pool', 'death_pool', 'funnel_4', 'funnel_5', 'invoiced'], true) ? null : 'second_pool',
            'admin_id' => auth('admin-api')->id(),
        ], $overrides));
    }

    protected function makeReason(): RejectionReason
    {
        return RejectionReason::create(['context' => 'lead', 'title' => 'دلیل تست', 'is_active' => true]);
    }

    public function test_lead_create_scores_and_links_customer(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $source = InputSource::create(['name' => 'Test Source', 'is_active' => true]);

        $this->postJson('/admin/leads', [
            'trade_name' => 'شرکت الف',
            'organizational_unit' => 'marketing',
            'full_name' => 'علی رضایی',
            'phone' => '09120000000',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'lead')
            ->assertJsonPath('data.pool', null)
            ->assertJsonPath('data.score', 10)
            ->assertJsonPath('data.customer.legal_name', 'شرکت الف');

        $lead = Lead::firstOrFail();
        $this->assertNotNull($lead->customer_id);
        $this->assertDatabaseHas('customers', ['legal_name' => 'شرکت الف']);
        $this->assertDatabaseHas('users', ['phone_number' => '09120000000']);
        $this->assertDatabaseHas('customer_user', ['customer_id' => $lead->customer_id]);
    }

    public function test_qualification_lists_leads_and_approve_assigns_pool(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->createLead(['trade_name' => 'شرکت تأییدشده']);

        $this->getJson('/admin/input-requests')
            ->assertOk()
            ->assertJsonPath('data.0.id', $lead->id);

        $this->postJson("/admin/input-requests/{$lead->id}/approve", [
            'action' => 'random_pool',
            'pool' => 'second_pool',
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_1_1')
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

    public function test_qualification_approve_records_evaluation_and_notifies_prospector(): void
    {
        app(NotificationSettings::class)->update('lead_evaluated', true);

        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->createLead();
        $prospector = $this->makeProspector();
        $this->assignProspector($lead, $prospector);

        $this->postJson("/admin/input-requests/{$lead->id}/approve", [
            'action' => 'assign_specialist',
            'pool' => 'second_pool',
        ])
            ->assertOk();

        $note = $lead->notes()->firstOrFail();
        $this->assertSame('evaluation', $note->stage);
        $this->assertSame('marketing', $note->side);
        $this->assertStringContainsString('پذیرفته شد', $note->body);
        $this->assertStringContainsString('Actor Admin', $note->body);
        $this->assertStringContainsString('Pro Spector', $note->body);

        $notification = $prospector->notifications()->firstOrFail();
        $this->assertSame('accepted', $notification->data['context']['result']);
        $this->assertSame($lead->id, $notification->data['context']['lead_id']);
        $this->assertStringContainsString('پذیرفته شد', $notification->data['body']);
        $this->assertStringContainsString('به شما تخصیص یافت', $notification->data['body']);
    }

    public function test_qualification_reject_records_evaluation_and_notifies_prospector(): void
    {
        app(NotificationSettings::class)->update('lead_evaluated', true);

        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->createLead();
        $reason = $this->makeReason();
        $prospector = $this->makeProspector();
        $this->assignProspector($lead, $prospector);

        $this->postJson("/admin/input-requests/{$lead->id}/reject", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'بودجه کافی ندارد',
        ])->assertNoContent();

        $note = $lead->notes()->firstOrFail();
        $this->assertSame('evaluation', $note->stage);
        $this->assertSame('marketing', $note->side);
        $this->assertStringContainsString('رد شد', $note->body);
        $this->assertStringContainsString('دلیل تست', $note->body);
        $this->assertStringContainsString('بودجه کافی ندارد', $note->body);
        $this->assertStringContainsString('استخر مرگ', $note->body);

        $notification = $prospector->notifications()->firstOrFail();
        $this->assertSame('rejected', $notification->data['context']['result']);
        $this->assertSame($lead->id, $notification->data['context']['lead_id']);
        $this->assertSame('دلیل تست', $notification->data['context']['reason']);
        $this->assertSame('بودجه کافی ندارد', $notification->data['context']['description']);
        $this->assertStringContainsString('رد شد', $notification->data['body']);
        $this->assertStringContainsString('دلیل تست', $notification->data['body']);
        $this->assertStringContainsString('بودجه کافی ندارد', $notification->data['body']);
        $this->assertStringContainsString('استخر مرگ', $notification->data['body']);
    }

    public function test_qualification_does_not_notify_prospector_who_is_the_evaluator(): void
    {
        app(NotificationSettings::class)->update('lead_evaluated', true);

        $prospector = $this->makeProspector();
        Permission::firstOrCreate(['name' => 'marketing.input-requests.manage', 'guard_name' => 'admin-api']);
        $prospector->givePermissionTo('marketing.input-requests.manage');
        $this->actingAs($prospector, 'admin-api');
        $lead = $this->createLead();

        $this->postJson("/admin/input-requests/{$lead->id}/approve", [
            'action' => 'assign_specialist',
            'pool' => 'second_pool',
        ])
            ->assertOk();

        $this->assertSame(0, $prospector->notifications()->count());
        $this->assertSame(1, $lead->notes()->count());
    }

    protected function makeProspector(): Admin
    {
        $prospector = Admin::create([
            'first_name' => 'Pro',
            'last_name' => 'Spector',
            'email' => 'prospector'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        Permission::firstOrCreate(['name' => 'marketing.leads.prospector', 'guard_name' => 'admin-api']);
        $prospector->givePermissionTo('marketing.leads.prospector');

        return $prospector;
    }

    protected function assignProspector(Lead $lead, Admin $prospector): LeadAssignment
    {
        $lead->update(['admin_id' => $prospector->id]);

        return LeadAssignment::create([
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

    public function test_request_lead_assigns_a_funnel_1_1_lead_to_admin(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_1_1', ['admin_id' => null]);

        $this->postJson('/admin/leads/request')
            ->assertOk()
            ->assertJsonPath('data.id', $lead->id)
            ->assertJsonPath('data.stage', 'funnel_1_1')
            ->assertJsonPath('data.admin_id', $admin->id);
    }

    public function test_return_to_pool_and_complete(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');

        $assigned = $this->makeLead('funnel_1_1', ['admin_id' => $admin->id]);
        $this->postJson("/admin/leads/{$assigned->id}/return-to-pool")
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_1_1');
        $this->assertDatabaseHas('leads', ['id' => $assigned->id, 'admin_id' => null]);

        $assigned2 = $this->makeLead('funnel_1_1');

        $this->postJson("/admin/leads/{$assigned2->id}/complete", [
            'order_size' => 'large',
            'purchase_intent' => 'approved_budget_defined_time',
        ])->assertOk()->assertJsonPath('data.stage', 'funnel_3');

        $assigned2->refresh();
        $assigned2->update(['admin_id' => $admin->id]);

        $slot = ShowroomSlot::create(['date' => '1405/02/01', 'start_time' => '09:00', 'end_time' => '10:00', 'status' => 'available']);

        $this->postJson("/admin/leads/{$assigned2->id}/complete", [
            'order_size' => 'large',
            'purchase_intent' => 'approved_budget_defined_time',
            'connection_type' => 'showroom',
            'showroom_slot_id' => $slot->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_3');

        $this->assertDatabaseHas('showroom_slots', ['id' => $slot->id, 'status' => 'reserved']);
        $this->assertDatabaseHas('sales_meetings', ['lead_id' => $assigned2->id, 'route' => 'showroom']);
    }

    public function test_schedule_invoice_and_reject_revive(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $slot = ShowroomSlot::create([
            'date' => '1405/01/01', 'start_time' => '09:00', 'end_time' => '10:00', 'status' => 'available',
        ]);
        $lead = $this->makeLead('funnel_3');

        $this->postJson("/admin/leads/{$lead->id}/schedule", ['showroom_slot_id' => $slot->id])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_3');
        $this->assertDatabaseHas('showroom_slots', ['id' => $slot->id, 'status' => 'reserved']);

        $this->postJson("/admin/leads/{$lead->id}/invoice")
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_4');

        $reason = $this->makeReason();
        $rejectable = $this->makeLead('funnel_1_1');
        $this->postJson("/admin/leads/{$rejectable->id}/reject", ['rejection_reason_id' => $reason->id])->assertNoContent();
        $this->assertDatabaseHas('leads', ['id' => $rejectable->id, 'stage' => 'cold_pool']);

        $this->postJson("/admin/leads/{$rejectable->id}/revive", ['contact_result' => 'پاسخ داد'])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_1_1');
    }

    public function test_switching_interaction_type_releases_the_showroom_slot(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $slot = ShowroomSlot::create(['date' => '1405/02/01', 'start_time' => '09:00', 'end_time' => '10:00', 'status' => 'available']);
        $lead = $this->makeLead('funnel_3');

        $this->postJson("/admin/leads/{$lead->id}/schedule", [
            'connection_type' => 'showroom',
            'showroom_slot_id' => $slot->id,
        ])->assertOk()->assertJsonPath('data.showroom_slot_id', $slot->id);

        $this->assertDatabaseHas('showroom_slots', ['id' => $slot->id, 'status' => 'reserved']);
        $this->assertDatabaseHas('sales_meetings', ['lead_id' => $lead->id, 'route' => 'showroom']);

        $this->postJson("/admin/leads/{$lead->id}/schedule", [
            'connection_type' => 'customer_site',
            'suggested_date' => '1405/02/05',
            'suggested_time' => '11:00',
            'customer_address' => 'خیابان آزادی',
        ])->assertOk()->assertJsonPath('data.showroom_slot_id', null);

        $this->assertDatabaseHas('showroom_slots', ['id' => $slot->id, 'status' => 'available']);
        $this->assertDatabaseMissing('sales_meetings', ['lead_id' => $lead->id, 'route' => 'showroom']);
        $this->assertDatabaseHas('sales_meetings', ['lead_id' => $lead->id, 'route' => 'customer_site', 'date' => '1405/02/05', 'time' => '11:00']);
    }

    public function test_lead_contact_phone_type_and_extension(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $source = InputSource::create(['name' => 'Test Source', 'is_active' => true]);

        $this->postJson('/admin/leads', [
            'trade_name' => 'شرکت تلفن',
            'organizational_unit' => 'marketing',
            'full_name' => 'علی رضایی',
            'phone_type' => 'fixed',
            'phone' => '02112345678',
            'phone_extension' => '123',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.phone', '02112345678')
            ->assertJsonPath('data.phone_type', 'fixed')
            ->assertJsonPath('data.phone_type_label', 'ثابت')
            ->assertJsonPath('data.phone_extension', '123');

        $lead = Lead::firstOrFail();

        $this->assertDatabaseHas('customer_user_phones', [
            'customer_user_id' => $lead->customer_user_id,
            'type' => 'fixed',
            'number' => '02112345678',
            'extension' => '123',
            'is_default' => true,
        ]);
    }

    public function test_lead_contact_phone_extension_requires_fixed_type(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $source = InputSource::create(['name' => 'Test Source', 'is_active' => true]);

        $this->postJson('/admin/leads', [
            'trade_name' => 'شرکت تلفن',
            'organizational_unit' => 'marketing',
            'full_name' => 'علی رضایی',
            'phone_type' => 'phone',
            'phone' => '09120000000',
            'phone_extension' => '123',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone_extension');
    }

    public function test_lead_update_syncs_additional_phones(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');
        $lead = $this->createLead();
        $lead->update(['admin_id' => $admin->id]);

        $this->putJson("/admin/leads/{$lead->id}", [
            'phone_type' => 'phone',
            'phone' => '09120000000',
            'phones' => [
                ['type' => 'phone', 'number' => '09120000001'],
                ['type' => 'fixed', 'number' => '02112345678', 'extension' => '456'],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.phone_type', 'phone')
            ->assertJsonCount(3, 'data.phones');

        $this->assertDatabaseHas('customer_user_phones', [
            'customer_user_id' => $lead->fresh()->customer_user_id,
            'type' => 'fixed',
            'number' => '02112345678',
            'extension' => '456',
            'is_default' => false,
        ]);
    }

    public function test_funnel_1_1_advance_saves_contact_customer_and_address(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_1_1');

        $state = State::create(['name' => 'تهران']);
        $city = City::create(['state_id' => $state->id, 'name' => 'تهران']);

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'phone' => '02112345678',
            'phone_type' => 'fixed',
            'phone_extension' => '123',
            'organizational_position' => 'manager',
            'contact_email' => 'contact@example.com',
            'industry' => 'other',
            'other_industry' => 'it_tech',
            'number_of_employees' => 50,
            'organization_email' => 'org@example.com',
            'city_id' => $city->id,
            'address_detail' => 'خیابان ولیعصر، پلاک ۱',
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_2_1');

        $lead->refresh();
        $customer = $lead->customer;
        $contactUser = $lead->customerUser->user;

        $this->assertSame('other', $customer->industry);
        $this->assertSame('it_tech', $customer->other_industry);
        $this->assertSame(50, $customer->number_of_employees);
        $this->assertSame('org@example.com', $customer->email);

        $this->assertSame('02112345678', $contactUser->phone_number);
        $this->assertSame('contact@example.com', $contactUser->email);
        $this->assertSame('manager', $lead->customerUser->organizational_position);

        $this->assertDatabaseHas('customer_addresses', [
            'customer_id' => $customer->id,
            'state_id' => $state->id,
            'city_id' => $city->id,
            'address_detail' => 'خیابان ولیعصر، پلاک ۱',
            'is_default' => true,
        ]);

        $this->assertDatabaseHas('customer_user_phones', [
            'customer_user_id' => $lead->customer_user_id,
            'type' => 'fixed',
            'number' => '02112345678',
            'extension' => '123',
            'is_default' => true,
        ]);
    }

    public function test_funnel_1_1_advance_requires_other_industry_when_industry_is_other(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_1_1');

        $state = State::create(['name' => 'تهران']);
        $city = City::create(['state_id' => $state->id, 'name' => 'تهران']);

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'phone' => '09120000000',
            'organizational_position' => 'manager',
            'industry' => 'other',
            'city_id' => $city->id,
            'address_detail' => 'آدرس',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('other_industry');
    }

    public function test_funnel_1_1_advance_requires_core_fields(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_1_1');

        $this->postJson("/admin/leads/{$lead->id}/advance", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'phone',
                'organizational_position',
                'industry',
                'city_id',
                'address_detail',
            ]);
    }

    public function test_funnel_1_1_advance_ignores_null_contact_email(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_1_1');

        $state = State::create(['name' => 'تهران']);
        $city = City::create(['state_id' => $state->id, 'name' => 'تهران']);

        $originalEmail = $lead->customerUser->user->email;

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'phone' => '09120000000',
            'organizational_position' => 'manager',
            'contact_email' => null,
            'industry' => 'it_tech',
            'city_id' => $city->id,
            'address_detail' => 'آدرس',
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_2_1');

        $this->assertSame($originalEmail, $lead->fresh()->customerUser->user->email);
    }

    public function test_funnel_2_1_advance_requires_order_size_and_request_title(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_2_1');

        $this->postJson("/admin/leads/{$lead->id}/advance", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['order_size', 'request_title']);

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'order_size' => 'large',
            'purchase_intent' => 'approved_budget_defined_time',
            'request_title' => 'کمپین تبلیغاتی',
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_2_2');

        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'order_size' => 'large']);
    }

    public function test_funnel_2_1_stone_lead_stays_and_saves_data_until_level_improves(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_2_1');

        $lead->customer->update(['industry' => 'it_tech']); // 6 × 2 = 12
        $lead->customerUser->update(['organizational_position' => 'consultant']); // 7 × 2 = 14
        // base: 12 + marketing unit 10 + 14 = 36; small 9 + no_budget 2 = 47 (Stone)

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'order_size' => 'small',
            'purchase_intent' => 'no_budget_curiosity',
            'request_title' => 'خرید کوچک',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['level']);

        $lead->refresh();
        $this->assertSame('funnel_2_1', $lead->stage?->value);
        $this->assertSame('small', $lead->order_size);
        $this->assertSame('no_budget_curiosity', $lead->purchase_intent);
        $this->assertSame(47, $lead->score);
        $this->assertSame(LeadLevel::Stone, $lead->level());

        // با تغییر انتخاب‌ها به سطح غیر Stone، ادامه به ۲-۲ مجاز است
        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'order_size' => 'large',
            'purchase_intent' => 'approved_budget_defined_time',
            'request_title' => 'خرید بزرگ',
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_2_2')
            ->assertJsonPath('data.score', 86)
            ->assertJsonPath('data.level', 'golden');
    }

    public function test_lead_rejection_reasons_support_not_interested_context(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        RejectionReason::create(['context' => 'lead_not_interested', 'title' => 'مشتری علاقه‌ای ندارد', 'is_active' => true]);
        RejectionReason::create(['context' => 'lead', 'title' => 'دلیل لید', 'is_active' => true]);

        $this->getJson('/admin/lead-rejection-reasons?context=lead_not_interested')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'مشتری علاقه‌ای ندارد');
    }

    public function test_funnel_3_advance_stores_not_interested_reason_without_rejecting(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_3');

        $reason = RejectionReason::create([
            'context' => 'lead_not_interested',
            'title' => 'مشتری علاقه‌ای ندارد',
            'is_active' => true,
        ]);

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'not_interested_reason_id' => $reason->id,
            'not_interested_notes' => 'تماس گرفته شد',
            'purchase_volume' => 100,
            'total_budget' => 5000000,
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_3')
            ->assertJsonPath('data.not_interested_reason.id', $reason->id)
            ->assertJsonPath('data.not_interested_reason_title', 'مشتری علاقه‌ای ندارد')
            ->assertJsonPath('data.not_interested_notes', 'تماس گرفته شد');

        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'stage' => 'funnel_3',
            'not_interested_reason_id' => $reason->id,
            'not_interested_reason_title' => 'مشتری علاقه‌ای ندارد',
            'not_interested_notes' => 'تماس گرفته شد',
        ]);
    }

    public function test_funnel_3_advance_stores_information_discrepancy(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_3');

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'information_discrepancy' => true,
            'information_discrepancy_notes' => 'اطلاعات محصولات با سفارش مطابقت ندارد.',
            'purchase_volume' => 100,
            'total_budget' => 5000000,
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_3')
            ->assertJsonPath('data.information_discrepancy', true)
            ->assertJsonPath('data.information_discrepancy_notes', 'اطلاعات محصولات با سفارش مطابقت ندارد.');

        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'stage' => 'funnel_3',
            'information_discrepancy' => true,
            'information_discrepancy_notes' => 'اطلاعات محصولات با سفارش مطابقت ندارد.',
        ]);
    }

    public function test_funnel_3_advance_requires_notes_when_discrepancy_is_true(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_3');

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'information_discrepancy' => true,
            'purchase_volume' => 100,
            'total_budget' => 5000000,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('information_discrepancy_notes');
    }

    public function test_funnel_3_advance_clears_notes_when_no_discrepancy(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_3');

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'information_discrepancy' => false,
            'information_discrepancy_notes' => 'این یادداشت باید پاک شود.',
            'purchase_volume' => 100,
            'total_budget' => 5000000,
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_3')
            ->assertJsonPath('data.information_discrepancy', false)
            ->assertJsonPath('data.information_discrepancy_notes', null);

        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'information_discrepancy' => false,
            'information_discrepancy_notes' => null,
        ]);
    }

    public function test_funnel_3_advance_rejects_reason_from_wrong_context(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_3');

        $reason = RejectionReason::create([
            'context' => 'lead',
            'title' => 'دلیل لید',
            'is_active' => true,
        ]);

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'not_interested_reason_id' => $reason->id,
            'purchase_volume' => 100,
            'total_budget' => 5000000,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('not_interested_reason_id');
    }

    public function test_funnel_3_advance_no_longer_requires_order_size(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_3');

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'purchase_volume' => 100,
            'total_budget' => 5000000,
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_3');
    }

    public function test_funnel_3_advance_requires_purchase_volume_and_total_budget(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_3');

        $this->postJson("/admin/leads/{$lead->id}/advance", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['purchase_volume', 'total_budget']);
    }

    public function test_funnel_3_advance_without_purchase_fields_does_not_issue_the_code(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_3');
        $lead->update(['purchase_volume' => 100, 'total_budget' => 5000000]);

        $reason = RejectionReason::create([
            'context' => 'lead_not_interested',
            'title' => 'Not interested',
            'is_active' => true,
        ]);

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'not_interested_reason_id' => $reason->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_3')
            ->assertJsonPath('data.lead_code', null);

        $this->assertNull($lead->fresh()->lead_code);
    }

    public function test_issuing_code_in_funnel_3_completes_the_scheduled_meeting(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_3');

        $meeting = $lead->salesMeetings()->create([
            'route' => 'customer_site',
            'status' => 'scheduled',
        ]);

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'order_size' => 'large',
            'purchase_volume' => 100,
            'total_budget' => 5000000,
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_3');

        $this->assertNotNull($lead->fresh()->lead_code);

        $this->assertDatabaseHas('sales_meetings', [
            'id' => $meeting->id,
            'status' => 'completed',
            'completion_percent' => 100,
        ]);

        $this->getJson('/admin/sales-meetings')
            ->assertOk()
            ->assertJsonPath('data.0.lead.stage', 'funnel_3')
            ->assertJsonPath('data.0.lead.stage_label', 'قیف ۳');
    }

    public function test_sales_meeting_schedule_label(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_3');

        $fastTrack = $lead->salesMeetings()->create([
            'route' => 'fast_track',
            'status' => 'scheduled',
        ]);

        $fastTrackCompleted = $lead->salesMeetings()->create([
            'route' => 'fast_track',
            'status' => 'completed',
            'completion_percent' => 100,
        ]);

        $scheduled = $lead->salesMeetings()->create([
            'route' => 'customer_site',
            'date' => '1405/02/05',
            'time' => '11:00',
            'status' => 'scheduled',
        ]);

        $unscheduled = $lead->salesMeetings()->create([
            'route' => 'customer_site',
            'status' => 'scheduled',
        ]);

        $this->getJson('/admin/sales-meetings')
            ->assertOk()
            ->assertJsonFragment(['id' => $fastTrack->id, 'schedule_label' => 'فست‌ترک', 'status_label' => 'در انتظار انجام'])
            ->assertJsonFragment(['id' => $fastTrackCompleted->id, 'status_label' => 'انجام شده'])
            ->assertJsonFragment(['id' => $scheduled->id, 'schedule_label' => null])
            ->assertJsonFragment(['id' => $unscheduled->id, 'schedule_label' => 'بدون زمان‌بندی']);
    }

    public function test_sales_meeting_completion_percent_matches_lead_stage(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $marketingLead = $this->makeLead('funnel_2_2');
        $marketingMeeting = $marketingLead->salesMeetings()->create([
            'route' => 'customer_site',
            'status' => 'scheduled',
        ]);

        $saleLead = $this->makeLead('funnel_3');
        $scheduled = $saleLead->salesMeetings()->create([
            'route' => 'customer_site',
            'status' => 'scheduled',
        ]);
        $completed = $saleLead->salesMeetings()->create([
            'route' => 'showroom',
            'status' => 'completed',
            'completion_percent' => 100,
        ]);

        $preInvoiceLead = $this->makeLead('funnel_5');
        $preInvoiceMeeting = $preInvoiceLead->salesMeetings()->create([
            'route' => 'customer_site',
            'status' => 'completed',
            'completion_percent' => 100,
        ]);

        $invoicedLead = $this->makeLead('invoiced');
        $invoicedMeeting = $invoicedLead->salesMeetings()->create([
            'route' => 'customer_site',
            'status' => 'completed',
            'completion_percent' => 100,
        ]);

        $this->getJson('/admin/sales-meetings')
            ->assertOk()
            ->assertJsonFragment(['id' => $marketingMeeting->id, 'completion_percent' => 30])
            ->assertJsonFragment(['id' => $scheduled->id, 'completion_percent' => 50])
            ->assertJsonFragment(['id' => $completed->id, 'completion_percent' => 50])
            ->assertJsonFragment(['id' => $preInvoiceMeeting->id, 'completion_percent' => 90])
            ->assertJsonFragment(['id' => $invoicedMeeting->id, 'completion_percent' => 100]);
    }

    public function test_sla_releases_overdue_assignments(): void
    {
        $admin = $this->makeAdmin('c@example.com');
        $lead = $this->makeLead('funnel_1_1', ['admin_id' => $admin->id]);

        LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'admin_id' => $admin->id,
            'role' => 'prospector',
            'stage' => 'funnel_1_1',
            'assigned_at' => now()->subDays(2),
            'deadline' => now()->subHour(),
        ]);

        $moved = (new SlaLeadAction)->execute();

        $this->assertSame(1, $moved);
        $this->assertNull($lead->fresh()->admin_id);
    }

    public function test_lead_stage_assignment_gets_sla_deadline_from_crm_sla_stages(): void
    {
        $admin = $this->makeAdmin('lead-sla@example.com');
        $lead = $this->makeLead('lead', ['admin_id' => null]);

        CrmSlaStage::create([
            'name' => 'لید',
            'key' => 'lead',
            'deadline_hours' => 24,
            'warning_percent' => 75,
        ]);

        (new ResolveLeadAssignmentAction)->assign($lead, $admin, 'prospector', 'lead');

        $assignment = LeadAssignment::where('lead_id', $lead->id)->whereNull('released_at')->firstOrFail();

        $this->assertNotNull($assignment->deadline);
        $this->assertSame(24 * 60, $assignment->sla_minutes);
    }

    public function test_reassigning_marketing_owner_resets_sla_and_clears_expired(): void
    {
        $this->actingAs($this->makeAdmin('actor@example.com'), 'admin-api');

        $permission = Permission::firstOrCreate(['name' => 'marketing.leads.prospector', 'guard_name' => 'admin-api']);
        $current = Admin::create([
            'first_name' => 'Current',
            'last_name' => 'Prospector',
            'email' => 'current-prospector@example.com',
            'password' => bcrypt('password'),
        ]);
        $current->givePermissionTo($permission);

        $target = Admin::create([
            'first_name' => 'Target',
            'last_name' => 'Prospector',
            'email' => 'target-prospector@example.com',
            'password' => bcrypt('password'),
        ]);
        $target->givePermissionTo($permission);

        CrmSlaStage::create([
            'name' => 'Funnel 1',
            'key' => 'funnel_1_1',
            'deadline_hours' => 24,
            'warning_percent' => 75,
        ]);

        $lead = $this->makeLead('funnel_1_1', [
            'admin_id' => $current->id,
            'sla_expired_at' => now(),
        ]);

        $oldAssignment = LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $current->id,
            'role' => 'prospector',
            'stage' => 'funnel_1_1',
            'assigned_at' => now()->subDay(),
            'deadline' => now()->subHour(),
            'sla_minutes' => 24 * 60,
        ]);

        $this->putJson("/admin/leads/{$lead->id}/assignee", [
            'assigned_admin_id' => $target->id,
        ])->assertOk()->assertJsonPath('data.admin_id', $target->id);

        $this->assertSame('reassigned', $oldAssignment->fresh()->released_reason);
        $this->assertNotNull($oldAssignment->fresh()->released_at);

        $newAssignment = LeadAssignment::where('lead_id', $lead->id)->whereNull('released_at')->firstOrFail();
        $this->assertSame($target->id, $newAssignment->admin_id);
        $this->assertSame('prospector', $newAssignment->role);
        $this->assertSame(24 * 60, $newAssignment->sla_minutes);
        $this->assertTrue($newAssignment->deadline->greaterThan(now()->addHours(23)));
        $this->assertNull($lead->fresh()->sla_expired_at);

        $this->getJson("/admin/leads/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.sla_expired', false)
            ->assertJsonPath('data.sla_minutes', 24 * 60);
    }

    public function test_reassigning_sales_owner_in_funnel_4_resets_sla_and_clears_expired(): void
    {
        $this->actingAs($this->makeAdmin('actor@example.com'), 'admin-api');

        $permission = Permission::firstOrCreate(['name' => 'sales.leads.negotiate', 'guard_name' => 'admin-api']);
        $current = Admin::create([
            'first_name' => 'Current',
            'last_name' => 'Negotiator',
            'email' => 'current-negotiator@example.com',
            'password' => bcrypt('password'),
        ]);
        $current->givePermissionTo($permission);

        $target = Admin::create([
            'first_name' => 'Target',
            'last_name' => 'Negotiator',
            'email' => 'target-negotiator@example.com',
            'password' => bcrypt('password'),
        ]);
        $target->givePermissionTo($permission);

        CrmSlaStage::create([
            'name' => 'پیش‌فاکتور',
            'key' => 'funnel_4',
            'deadline_hours' => 24,
            'warning_percent' => 75,
        ]);

        $lead = $this->makeLead('funnel_4', [
            'admin_id' => $current->id,
            'sla_expired_at' => now(),
        ]);

        $oldAssignment = LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $current->id,
            'role' => 'negotiator',
            'stage' => 'funnel_4',
            'assigned_at' => now()->subDay(),
            'deadline' => now()->subHour(),
            'sla_minutes' => 24 * 60,
        ]);

        $this->putJson("/admin/leads/{$lead->id}/assignee", [
            'assigned_admin_id' => $target->id,
        ])->assertOk()->assertJsonPath('data.admin_id', $target->id);

        $this->assertSame('reassigned', $oldAssignment->fresh()->released_reason);

        $newAssignment = LeadAssignment::where('lead_id', $lead->id)->whereNull('released_at')->firstOrFail();
        $this->assertSame($target->id, $newAssignment->admin_id);
        $this->assertSame('negotiator', $newAssignment->role);
        $this->assertSame(24 * 60, $newAssignment->sla_minutes);
        $this->assertTrue($newAssignment->deadline->greaterThan(now()->addHours(23)));
        $this->assertNull($lead->fresh()->sla_expired_at);

        $this->getJson("/admin/leads/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.sla_expired', false)
            ->assertJsonPath('data.sla_minutes', 24 * 60);
    }

    public function test_reassigning_sales_owner_in_funnel_3_keeps_timer_off_before_attendance(): void
    {
        $this->actingAs($this->makeAdmin('actor@example.com'), 'admin-api');

        $permission = Permission::firstOrCreate(['name' => 'sales.leads.negotiate', 'guard_name' => 'admin-api']);
        $current = Admin::create([
            'first_name' => 'Current',
            'last_name' => 'Negotiator',
            'email' => 'current-f3@example.com',
            'password' => bcrypt('password'),
        ]);
        $current->givePermissionTo($permission);

        $target = Admin::create([
            'first_name' => 'Target',
            'last_name' => 'Negotiator',
            'email' => 'target-f3@example.com',
            'password' => bcrypt('password'),
        ]);
        $target->givePermissionTo($permission);

        CrmSlaStage::updateOrCreate(['key' => 'funnel_3'], [
            'name' => 'قیف ۳',
            'deadline_hours' => 24,
            'warning_percent' => 75,
        ]);

        $lead = $this->makeLead('funnel_3', ['admin_id' => $current->id]);

        LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $current->id,
            'role' => 'negotiator',
            'stage' => 'funnel_3',
            'assigned_at' => now()->subHour(),
            'deadline' => null,
            'sla_minutes' => null,
        ]);

        $this->putJson("/admin/leads/{$lead->id}/assignee", [
            'assigned_admin_id' => $target->id,
        ])->assertOk();

        $newAssignment = LeadAssignment::where('lead_id', $lead->id)->whereNull('released_at')->firstOrFail();
        $this->assertSame($target->id, $newAssignment->admin_id);
        $this->assertNull($newAssignment->deadline);
        $this->assertNull($newAssignment->sla_minutes);
    }

    public function test_reassigning_sales_owner_in_funnel_3_restarts_timer_after_attendance(): void
    {
        $this->actingAs($this->makeAdmin('actor@example.com'), 'admin-api');

        $permission = Permission::firstOrCreate(['name' => 'sales.leads.negotiate', 'guard_name' => 'admin-api']);
        $current = Admin::create([
            'first_name' => 'Current',
            'last_name' => 'Negotiator',
            'email' => 'current-f3-attended@example.com',
            'password' => bcrypt('password'),
        ]);
        $current->givePermissionTo($permission);

        $target = Admin::create([
            'first_name' => 'Target',
            'last_name' => 'Negotiator',
            'email' => 'target-f3-attended@example.com',
            'password' => bcrypt('password'),
        ]);
        $target->givePermissionTo($permission);

        CrmSlaStage::updateOrCreate(['key' => 'funnel_3'], [
            'name' => 'قیف ۳',
            'deadline_hours' => 24,
            'warning_percent' => 75,
        ]);

        $lead = $this->makeLead('funnel_3', ['admin_id' => $current->id]);

        SalesMeeting::create([
            'lead_id' => $lead->id,
            'expert_id' => $current->id,
            'route' => 'fast_track',
            'status' => 'completed',
            'completion_percent' => 100,
        ]);

        LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $current->id,
            'role' => 'negotiator',
            'stage' => 'funnel_3',
            'assigned_at' => now()->subHours(2),
            'deadline' => now()->addHours(2),
            'sla_minutes' => 24 * 60,
        ]);

        $this->putJson("/admin/leads/{$lead->id}/assignee", [
            'assigned_admin_id' => $target->id,
        ])->assertOk();

        $newAssignment = LeadAssignment::where('lead_id', $lead->id)->whereNull('released_at')->firstOrFail();
        $this->assertSame($target->id, $newAssignment->admin_id);
        $this->assertSame(24 * 60, $newAssignment->sla_minutes);
        $this->assertTrue($newAssignment->deadline->greaterThan(now()->addHours(23)));
    }

    public function test_reassigning_sales_meeting_updates_lead_owner_and_resets_sla(): void
    {
        $this->actingAs($this->makeAdmin('actor@example.com'), 'admin-api');

        $permission = Permission::firstOrCreate(['name' => 'sales.leads.negotiate', 'guard_name' => 'admin-api']);
        $current = Admin::create([
            'first_name' => 'Current',
            'last_name' => 'Negotiator',
            'email' => 'meeting-current@example.com',
            'password' => bcrypt('password'),
        ]);
        $current->givePermissionTo($permission);

        $target = Admin::create([
            'first_name' => 'Target',
            'last_name' => 'Negotiator',
            'email' => 'meeting-target@example.com',
            'password' => bcrypt('password'),
        ]);
        $target->givePermissionTo($permission);

        CrmSlaStage::create([
            'name' => 'پیش‌فاکتور',
            'key' => 'funnel_4',
            'deadline_hours' => 24,
            'warning_percent' => 75,
        ]);

        $lead = $this->makeLead('funnel_4', [
            'admin_id' => $current->id,
            'sla_expired_at' => now(),
        ]);

        LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $current->id,
            'role' => 'negotiator',
            'stage' => 'funnel_4',
            'assigned_at' => now()->subDay(),
            'deadline' => now()->subHour(),
            'sla_minutes' => 24 * 60,
        ]);

        $meeting = SalesMeeting::create([
            'lead_id' => $lead->id,
            'expert_id' => $current->id,
            'route' => 'fast_track',
            'status' => 'scheduled',
        ]);

        $this->putJson("/admin/sales-meetings/{$meeting->id}/assignee", [
            'assigned_admin_id' => $target->id,
        ])->assertOk();

        $this->assertSame($target->id, $meeting->fresh()->expert_id);
        $this->assertSame($target->id, $lead->fresh()->admin_id);
        $this->assertNull($lead->fresh()->sla_expired_at);

        $newAssignment = LeadAssignment::where('lead_id', $lead->id)->whereNull('released_at')->firstOrFail();
        $this->assertSame(24 * 60, $newAssignment->sla_minutes);
        $this->assertTrue($newAssignment->deadline->greaterThan(now()->addHours(23)));
    }

    public function test_stats_notes_and_rejection_reasons(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_1_1');
        $this->makeReason();

        $this->getJson('/admin/leads/stats')
            ->assertOk()
            ->assertJsonPath('data.funnel_1_1', 1)
            ->assertJsonPath('data.total', 1);

        $this->postJson("/admin/leads/{$lead->id}/notes", ['body' => 'یادداشت'])->assertOk();
        $this->getJson("/admin/leads/{$lead->id}/notes")->assertOk()->assertJsonPath('data.0.body', 'یادداشت');

        $this->getJson('/admin/lead-rejection-reasons')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_lead_notes_capture_side_stage_and_lead_code(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $marketingLead = $this->makeLead('funnel_1_1');
        $marketingLead->update(['lead_code' => '11111']);

        $this->postJson("/admin/leads/{$marketingLead->id}/notes", ['body' => 'یادداشت بازاریابی'])
            ->assertOk()
            ->assertJsonPath('data.side', 'marketing')
            ->assertJsonPath('data.stage', 'funnel_1_1')
            ->assertJsonPath('data.lead_id', $marketingLead->id)
            ->assertJsonPath('data.lead_code', '11111');

        $saleLead = $this->makeLead('funnel_3');
        $saleLead->update(['lead_code' => '22222']);

        $this->postJson("/admin/leads/{$saleLead->id}/notes", ['body' => 'یادداشت فروش'])
            ->assertOk()
            ->assertJsonPath('data.side', 'sale')
            ->assertJsonPath('data.stage', 'funnel_3')
            ->assertJsonPath('data.lead_id', $saleLead->id)
            ->assertJsonPath('data.lead_code', '22222');

        $evaluationLead = $this->makeLead('lead');

        $this->postJson("/admin/leads/{$evaluationLead->id}/notes", ['body' => 'یادداشت ارزیابی'])
            ->assertOk()
            ->assertJsonPath('data.side', 'marketing')
            ->assertJsonPath('data.stage', 'evaluation');
    }

    public function test_lead_creation_note_is_marked_lead_create(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $source = InputSource::create(['name' => 'Test Source', 'is_active' => true]);

        $this->postJson('/admin/leads', [
            'trade_name' => 'شرکت یادداشت',
            'organizational_unit' => 'marketing',
            'full_name' => 'علی رضایی',
            'phone' => '09120000000',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
            'note' => 'یادداشت ایجاد',
        ])->assertOk();

        $note = Lead::latest('id')->firstOrFail()->notes()->firstOrFail();

        $this->assertSame('marketing', $note->side);
        $this->assertSame('lead_create', $note->stage);
    }

    public function test_sales_meeting_exposes_notes_with_side_stage_and_lead_code(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead('funnel_3');
        $lead->update(['lead_code' => '33333']);

        $meeting = $lead->salesMeetings()->create([
            'route' => 'customer_site',
            'status' => 'scheduled',
        ]);

        $meeting->notes()->create([
            'body' => 'یادداشت جلسه',
            'side' => 'sale',
            'stage' => 'funnel_3',
            'noted_by' => $this->makeAdmin('note@example.com')->id,
        ]);

        $this->getJson('/admin/sales-meetings')
            ->assertOk()
            ->assertJsonPath('data.0.notes.0.side', 'sale')
            ->assertJsonPath('data.0.notes.0.stage', 'funnel_3')
            ->assertJsonPath('data.0.notes.0.lead_id', $lead->id)
            ->assertJsonPath('data.0.notes.0.lead_code', '33333');
    }

    public function test_notes_feed_combines_lead_and_meeting_notes_excluding_crm(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead('funnel_3');
        $lead->update(['lead_code' => '55555']);

        $meeting1 = SalesMeeting::create([
            'lead_id' => $lead->id,
            'route' => 'showroom',
            'date' => '1405/08/20',
            'time' => '09:00',
            'status' => 'scheduled',
        ]);
        $meeting2 = SalesMeeting::create([
            'lead_id' => $lead->id,
            'route' => 'customer_site',
            'date' => '1405/08/21',
            'time' => '10:00',
            'status' => 'scheduled',
        ]);

        $lead->notes()->create(['body' => 'lead note', 'side' => 'marketing', 'stage' => 'funnel_1_1', 'noted_by' => $admin->id]);
        $meeting1->notes()->create(['body' => 'meeting 1 note', 'side' => 'sale', 'stage' => 'funnel_3', 'noted_by' => $admin->id]);
        $meeting2->notes()->create(['body' => 'meeting 2 note', 'side' => 'sale', 'stage' => 'funnel_3', 'noted_by' => $admin->id]);
        $meeting1->notes()->create(['body' => 'crm note', 'side' => 'crm', 'stage' => 'funnel_3', 'noted_by' => $admin->id]);

        $otherLead = $this->makeLead('funnel_3');
        $otherMeeting = SalesMeeting::create(['lead_id' => $otherLead->id, 'route' => 'showroom', 'status' => 'scheduled']);
        $otherMeeting->notes()->create(['body' => 'other lead note', 'side' => 'sale', 'stage' => 'funnel_3', 'noted_by' => $admin->id]);

        $response = $this->getJson("/admin/leads/{$lead->id}/notes-feed")->assertOk();
        $response->assertJsonCount(3, 'data.notes');

        $notes = collect($response->json('data.notes'));
        $this->assertSame(['meeting 2 note', 'meeting 1 note', 'lead note'], $notes->pluck('body')->all());
        $this->assertSame('meeting', $notes[0]['source']);
        $this->assertSame($meeting2->id, $notes[0]['meeting']['id']);
        $this->assertSame('customer_site', $notes[0]['meeting']['route']);
        $this->assertSame($lead->id, $notes[0]['lead_id']);
        $this->assertSame('55555', $notes[0]['lead_code']);
        $this->assertSame($admin->id, $notes[0]['author']['id']);
        $this->assertSame('lead', $notes[2]['source']);
        $this->assertNull($notes[2]['meeting']);
        $this->assertNotContains('crm note', $notes->pluck('body')->all());
        $this->assertNotContains('other lead note', $notes->pluck('body')->all());
    }

    public function test_notes_feed_requires_lead_view_access(): void
    {
        $lead = $this->makeLead('funnel_1_1');

        $outsider = Admin::create([
            'first_name' => 'Out',
            'last_name' => 'Sider',
            'email' => 'outsider'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $this->actingAs($outsider, 'admin-api');

        $this->getJson("/admin/leads/{$lead->id}/notes-feed")->assertForbidden();
    }

    public function test_notes_feed_is_readable_by_super_negotiator_for_sale_stage_lead(): void
    {
        $lead = $this->makeLead('funnel_3');
        $lead->notes()->create(['body' => 'sale note', 'side' => 'sale', 'stage' => 'funnel_3']);

        $superNegotiator = Admin::create([
            'first_name' => 'Super',
            'last_name' => 'Negotiator',
            'email' => 'superneg'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        Permission::firstOrCreate(['name' => 'sales.leads.super-negotiator', 'guard_name' => 'admin-api']);
        $superNegotiator->givePermissionTo('sales.leads.super-negotiator');

        $this->actingAs($superNegotiator, 'admin-api');

        $this->getJson("/admin/leads/{$lead->id}/notes-feed")
            ->assertOk()
            ->assertJsonCount(1, 'data.notes')
            ->assertJsonPath('data.notes.0.body', 'sale note');
    }

    public function test_superadmin_must_be_assigned_to_complete_lead_data(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_1_1', ['admin_id' => null]);

        $this->putJson("/admin/leads/{$lead->id}", ['request_title' => 'Blocked'])->assertForbidden();

        $this->postJson("/admin/leads/{$lead->id}/take")
            ->assertOk()
            ->assertJsonPath('data.admin_id', $admin->id);

        $this->putJson("/admin/leads/{$lead->id}", ['request_title' => 'Allowed'])->assertOk();
    }

    public function test_my_leads_only_returns_leads_assigned_to_me(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');
        $other = $this->makeAdmin('other@example.com');

        $mine = $this->makeLead('funnel_2_1', ['admin_id' => $admin->id]);
        $this->makeLead('funnel_2_1', ['admin_id' => $other->id]);
        $this->makeLead('funnel_1_1', ['admin_id' => null]);

        $this->getJson('/admin/leads/my')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id);
    }

    public function test_my_leads_can_exclude_unevaluated_leads(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');

        $this->makeLead('lead', ['admin_id' => $admin->id]);
        $evaluated = $this->makeLead('funnel_1_1', ['admin_id' => $admin->id]);

        $this->getJson('/admin/leads/my')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/admin/leads/my?exclude_stage=lead')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $evaluated->id);
    }

    public function test_completing_a_lead_clears_marketing_ownership(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_1_1', ['admin_id' => $admin->id]);

        $this->postJson("/admin/leads/{$lead->id}/complete", [
            'order_size' => 'large',
            'purchase_intent' => 'approved_budget_defined_time',
            'connection_type' => 'customer_site',
        ])->assertOk()->assertJsonPath('data.stage', 'funnel_3');

        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'stage' => 'funnel_3', 'admin_id' => null]);
    }

    public function test_sales_request_assigns_a_funnel_3_lead(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead('funnel_3', ['admin_id' => null]);
        $this->makeLead('funnel_1_1', ['admin_id' => $this->makeAdmin('b@example.com')->id]);

        $this->postJson('/admin/sales/request')
            ->assertOk()
            ->assertJsonPath('data.id', $lead->id)
            ->assertJsonPath('data.stage', 'funnel_3')
            ->assertJsonPath('data.admin_id', $admin->id);
    }

    public function test_marketing_handoff_releases_prospector_and_sales_request_claims(): void
    {
        $this->actingAs($marketing = $this->makeAdmin('marketing@example.com'), 'admin-api');
        $lead = $this->makeLead('funnel_2_2', ['admin_id' => $marketing->id]);

        LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $marketing->id,
            'role' => 'prospector',
            'stage' => 'funnel_2_2',
            'assigned_at' => now(),
        ]);

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'connection_type' => 'customer_site',
            'customer_site_suggested_date' => '1405/02/05',
            'customer_site_suggested_time' => '11:00',
            'customer_site_address' => 'خیابان آزادی',
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_3')
            ->assertJsonPath('data.admin_id', null);

        $assignment = LeadAssignment::where('lead_id', $lead->id)->where('role', 'prospector')->firstOrFail();
        $this->assertNotNull($assignment->released_at);
        $this->assertSame('handoff', $assignment->released_reason);

        $meeting = $lead->salesMeetings()->firstOrFail();
        $this->assertNull($meeting->expert_id);

        $this->actingAs($sales = $this->makeAdmin('sales@example.com'), 'admin-api');

        $this->postJson('/admin/sales/request')
            ->assertOk()
            ->assertJsonPath('data.id', $lead->id)
            ->assertJsonPath('data.admin_id', $sales->id);

        $this->assertDatabaseHas('lead_assignments', [
            'lead_id' => $lead->id,
            'role' => 'negotiator',
            'admin_id' => $sales->id,
        ]);
        $this->assertSame($sales->id, $lead->salesMeetings()->firstOrFail()->expert_id);
    }

    public function test_sales_final_info_can_be_set_on_a_sale_stage_lead(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_3');

        $this->postJson("/admin/sales/leads/{$lead->id}/final-info", [
            'total_budget' => 5000000,
            'purchase_volume' => 120,
        ])->assertOk();

        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'total_budget' => 5000000, 'purchase_volume' => 120]);
    }

    public function test_sales_final_info_is_rejected_outside_sale_stages(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_2_1');

        $this->postJson("/admin/sales/leads/{$lead->id}/final-info", [
            'total_budget' => 5000000,
        ])->assertStatus(422)->assertJsonValidationErrors('lead');
    }

    public function test_sales_products_can_be_set_on_a_sale_stage_lead(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $bundle = Bundle::create(['name' => 'Bundle', 'slug' => 'bundle-'.Str::random(5)]);
        $lead = $this->makeLead('funnel_3');

        $this->postJson("/admin/sales/leads/{$lead->id}/products", [
            'requested_products' => [
                ['bundle_id' => $bundle->id, 'quantity' => 2],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('lead_items', ['lead_id' => $lead->id, 'bundle_id' => $bundle->id, 'quantity' => 2]);
    }

    public function test_finalize_requires_budget_volume_and_products(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_3');

        $this->postJson("/admin/sales/leads/{$lead->id}/finalize")
            ->assertStatus(422)
            ->assertJsonValidationErrors('total_budget');
    }

    public function test_sales_reject_sends_lead_to_cold_pool(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_3');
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

    public function test_sales_reject_is_blocked_in_pre_invoice_stages(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $reason = $this->makeReason();

        foreach (['funnel_4', 'funnel_5', 'invoiced'] as $stage) {
            $lead = $this->makeLead($stage);

            $this->postJson("/admin/sales/leads/{$lead->id}/reject", [
                'rejection_reason_id' => $reason->id,
                'rejection_notes' => 'تست لغو در پیش‌فاکتور',
            ])->assertStatus(422)->assertJsonValidationErrors('lead');

            $this->assertDatabaseHas('leads', [
                'id' => $lead->id,
                'stage' => $stage,
            ]);
        }
    }

    public function test_assigning_fast_track_lead_in_funnel_3_starts_sla_timer(): void
    {
        $this->actingAs($this->makeAdmin('actor@example.com'), 'admin-api');

        $permission = Permission::firstOrCreate(['name' => 'sales.leads.negotiate', 'guard_name' => 'admin-api']);
        $negotiator = Admin::create([
            'first_name' => 'Fast',
            'last_name' => 'Negotiator',
            'email' => 'fast-negotiator@example.com',
            'password' => bcrypt('password'),
        ]);
        $negotiator->givePermissionTo($permission);

        CrmSlaStage::updateOrCreate(['key' => 'funnel_3'], [
            'name' => 'قیف ۳',
            'deadline_hours' => 24,
            'warning_percent' => 75,
        ]);

        $lead = $this->makeLead('funnel_3', [
            'admin_id' => null,
            'connection_type' => 'fast_track',
        ]);

        (new ResolveLeadAssignmentAction)->assign($lead, $negotiator, 'negotiator', 'funnel_3');

        $assignment = LeadAssignment::where('lead_id', $lead->id)->whereNull('released_at')->firstOrFail();
        $this->assertSame(24 * 60, $assignment->sla_minutes);
        $this->assertNotNull($assignment->deadline);
        $this->assertTrue($assignment->deadline->greaterThan(now()->addHours(23)));
    }

    public function test_sales_request_for_fast_track_lead_starts_sla_timer(): void
    {
        $this->actingAs($this->makeAdmin('actor@example.com'), 'admin-api');

        CrmSlaStage::updateOrCreate(['key' => 'funnel_3'], [
            'name' => 'قیف ۳',
            'deadline_hours' => 24,
            'warning_percent' => 75,
        ]);

        $lead = $this->makeLead('funnel_3', [
            'admin_id' => null,
            'connection_type' => 'fast_track',
        ]);

        $this->postJson('/admin/sales/request', ['lead_id' => $lead->id])
            ->assertOk()
            ->assertJsonPath('data.id', $lead->id);

        $assignment = LeadAssignment::where('lead_id', $lead->id)->whereNull('released_at')->firstOrFail();
        $this->assertSame(24 * 60, $assignment->sla_minutes);
        $this->assertNotNull($assignment->deadline);
        $this->assertTrue($assignment->deadline->greaterThan(now()->addHours(23)));
    }

    public function test_reassigning_fast_track_lead_in_funnel_3_restarts_sla_timer(): void
    {
        $this->actingAs($this->makeAdmin('actor@example.com'), 'admin-api');

        $permission = Permission::firstOrCreate(['name' => 'sales.leads.negotiate', 'guard_name' => 'admin-api']);
        $current = Admin::create([
            'first_name' => 'Current',
            'last_name' => 'Fast',
            'email' => 'fast-current@example.com',
            'password' => bcrypt('password'),
        ]);
        $current->givePermissionTo($permission);

        $target = Admin::create([
            'first_name' => 'Target',
            'last_name' => 'Fast',
            'email' => 'fast-target@example.com',
            'password' => bcrypt('password'),
        ]);
        $target->givePermissionTo($permission);

        CrmSlaStage::updateOrCreate(['key' => 'funnel_3'], [
            'name' => 'قیف ۳',
            'deadline_hours' => 24,
            'warning_percent' => 75,
        ]);

        $lead = $this->makeLead('funnel_3', [
            'admin_id' => $current->id,
            'connection_type' => 'fast_track',
        ]);

        LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => 'marketing',
            'admin_id' => $current->id,
            'role' => 'negotiator',
            'stage' => 'funnel_3',
            'assigned_at' => now()->subHours(2),
            'deadline' => null,
            'sla_minutes' => null,
        ]);

        $this->putJson("/admin/leads/{$lead->id}/assignee", [
            'assigned_admin_id' => $target->id,
        ])->assertOk();

        $newAssignment = LeadAssignment::where('lead_id', $lead->id)->whereNull('released_at')->firstOrFail();
        $this->assertSame($target->id, $newAssignment->admin_id);
        $this->assertSame(24 * 60, $newAssignment->sla_minutes);
        $this->assertNotNull($newAssignment->deadline);
        $this->assertTrue($newAssignment->deadline->greaterThan(now()->addHours(23)));
    }

    public function test_lead_resource_exposes_completed_meeting_flag(): void
    {
        $this->actingAs($admin = $this->makeAdmin(), 'admin-api');
        $lead = $this->makeLead('funnel_3', ['admin_id' => $admin->id]);

        $this->getJson("/admin/leads/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.has_completed_meeting', false);

        $meeting = SalesMeeting::create([
            'lead_id' => $lead->id,
            'expert_id' => $admin->id,
            'route' => 'fast_track',
            'status' => 'scheduled',
        ]);

        $this->getJson("/admin/leads/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.has_completed_meeting', false);

        $meeting->update([
            'status' => 'completed',
            'completion_percent' => 100,
        ]);

        $this->getJson("/admin/leads/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.has_completed_meeting', true);
    }
}
