<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\City;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\State;
use App\Models\User;
use App\Support\AppSettings;
use App\Support\LeadOptions;
use App\Support\LeadScoreCalculator;
use App\Support\NotificationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeadDiscrepancyTest extends TestCase
{
    use RefreshDatabase;

    protected function makeTeamLead(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'marketing-team-lead', 'guard_name' => 'admin-api']);

        Permission::firstOrCreate(['name' => 'marketing.leads.manage', 'guard_name' => 'admin-api']);
        Permission::firstOrCreate(['name' => 'marketing.leads.death-pool.view', 'guard_name' => 'admin-api']);
        Permission::firstOrCreate(['name' => 'marketing.leads.death-pool.manage', 'guard_name' => 'admin-api']);
        $role->givePermissionTo([
            'marketing.leads.manage',
            'marketing.leads.death-pool.view',
            'marketing.leads.death-pool.manage',
        ]);

        $admin = Admin::create([
            'first_name' => 'Team',
            'last_name' => 'Lead',
            'email' => 'team-lead'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeNonTeamLeadWithManagePermission(): Admin
    {
        Permission::firstOrCreate(['name' => 'marketing.leads.manage', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Other',
            'last_name' => 'Admin',
            'email' => 'other'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $admin->givePermissionTo('marketing.leads.manage');

        return $admin;
    }

    protected function makeSalesManager(): Admin
    {
        Permission::firstOrCreate([
            'name' => 'sales.leads.super-negotiator',
            'guard_name' => 'admin-api',
        ]);

        $admin = Admin::create([
            'first_name' => 'Sales',
            'last_name' => 'Manager',
            'email' => 'sales-manager'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $admin->givePermissionTo('sales.leads.super-negotiator');

        return $admin;
    }

    protected function makeNegotiator(): Admin
    {
        Permission::firstOrCreate(['name' => 'sales.leads.negotiate', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Sales',
            'last_name' => 'Negotiator',
            'email' => 'negotiator'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $admin->givePermissionTo('sales.leads.negotiate');

        return $admin;
    }

    /**
     * @return array{0: Lead, 1: City}
     */
    protected function makeDiscrepantLead(string $stage = 'funnel_3'): array
    {
        $state = State::create(['name' => 'تهران']);
        $city = City::create(['state_id' => $state->id, 'name' => 'تهران']);

        $customer = Customer::create([
            'legal_name' => 'شرکت قدیمی',
            'trade_name' => 'نام تجاری قدیمی',
            'industry' => 'fmcg',
            'number_of_employees' => 10,
            'email' => 'old-org@example.com',
        ]);
        $customer->addresses()->create([
            'address_name' => 'آدرس اصلی',
            'state_id' => $state->id,
            'city_id' => $city->id,
            'address_detail' => 'آدرس قدیمی',
            'postal_code' => '1111111111',
            'is_default' => true,
        ]);

        $user = User::create([
            'first_name' => 'علی',
            'last_name' => 'قدیمی',
            'phone_number' => '09'.random_int(100000000, 999999999),
            'email' => 'old-contact'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $customerUser = $customer->customerUsers()->create([
            'user_id' => $user->id,
            'organizational_unit' => 'marketing',
            'organizational_position' => 'expert',
            'is_default' => true,
        ]);

        $lead = Lead::create([
            'customer_id' => $customer->id,
            'customer_user_id' => $customerUser->id,
            'stage' => $stage,
            'information_discrepancy' => true,
            'information_discrepancy_notes' => 'اطلاعات تماس و صنعت مشتری اشتباه است.',
            'information_gate_completed_at' => now(),
            'order_size' => 'medium',
            'purchase_intent' => 'research_comparison',
            'request_title' => 'عنوان قدیمی',
        ]);

        return [$lead, $city];
    }

    /**
     * @return array<string, mixed>
     */
    protected function updatePayload(City $city): array
    {
        return [
            'full_name' => 'نام جدید رابط',
            'phone' => '09121112233',
            'phone_type' => 'phone',
            'organizational_position' => 'manager',
            'contact_email' => 'new-contact@example.com',
            'phones' => [
                ['type' => 'fixed', 'number' => '02188889999', 'extension' => '123'],
            ],
            'industry' => 'it_tech',
            'other_industry' => null,
            'number_of_employees' => 250,
            'organization_email' => 'new-org@example.com',
            'city_id' => $city->id,
            'address_detail' => 'آدرس جدید',
            'address_name' => 'آدرس اصلی',
            'postal_code' => '1234567890',
            'input_source_id' => null,
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'referrer_name' => 'معرف جدید',
            'referrer_phone' => '09120000001',
            'other_channel_name' => null,
            'order_size' => 'small',
            'purchase_intent' => 'no_budget_curiosity',
            'request_category_id' => null,
            'request_title' => 'عنوان اصلاح‌شده',
            'connection_type' => 'customer_site',
            'customer_site_suggested_date' => '1405/02/05',
            'customer_site_suggested_time' => '11:00',
            'customer_site_address' => 'آدرس محل مشتری جدید',
            'showroom_slot_id' => null,
        ];
    }

    public function test_team_lead_can_confirm_discrepancy(): void
    {
        $teamLead = $this->makeTeamLead();
        [$lead] = $this->makeDiscrepantLead();

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/discrepancy-review", ['confirmed' => true])
            ->assertOk()
            ->assertJsonPath('data.information_discrepancy', true)
            ->assertJsonPath('data.information_discrepancy_status', 'confirmed')
            ->assertJsonPath('data.can_review_discrepancy', false)
            ->assertJsonPath('data.can_edit_discrepancy_customer', true);

        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'stage' => 'funnel_3',
            'information_discrepancy' => true,
            'information_discrepancy_status' => 'confirmed',
            'information_discrepancy_reviewed_by' => $teamLead->id,
            'death_pool_permanent' => false,
        ]);

        $this->assertDatabaseHas('notes', [
            'notable_type' => Lead::class,
            'notable_id' => $lead->id,
            'noted_by' => $teamLead->id,
        ]);
    }

    public function test_non_team_lead_cannot_review_or_edit_discrepancy(): void
    {
        $other = $this->makeNonTeamLeadWithManagePermission();
        [$lead, $city] = $this->makeDiscrepantLead();

        $this->actingAs($other, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/discrepancy-review", ['confirmed' => true])
            ->assertForbidden();

        $lead->update([
            'information_discrepancy_status' => Lead::DISCREPANCY_STATUS_CONFIRMED,
            'information_discrepancy_reviewed_by' => $other->id,
            'information_discrepancy_reviewed_at' => now(),
        ]);

        $this->actingAs($other, 'admin-api')
            ->putJson("/admin/leads/{$lead->id}/discrepancy-customer", $this->updatePayload($city))
            ->assertForbidden();
    }

    public function test_team_lead_can_reject_discrepancy_and_tag_is_removed(): void
    {
        $teamLead = $this->makeTeamLead();
        [$lead] = $this->makeDiscrepantLead();

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/discrepancy-review", ['confirmed' => false])
            ->assertOk()
            ->assertJsonPath('data.information_discrepancy', false)
            ->assertJsonPath('data.information_discrepancy_notes', null)
            ->assertJsonPath('data.information_discrepancy_status', 'rejected');

        $lead->refresh();
        $this->assertFalse($lead->information_discrepancy);
        $this->assertNull($lead->information_discrepancy_notes);
        $this->assertSame('rejected', $lead->information_discrepancy_status);
        $this->assertSame($teamLead->id, $lead->information_discrepancy_reviewed_by);

        $note = $lead->notes()->firstOrFail();
        $this->assertStringContainsString('تأیید نشد', $note->body);
        $this->assertStringContainsString('اطلاعات تماس و صنعت مشتری اشتباه است.', $note->body);
    }

    public function test_review_cannot_be_repeated_after_rejection(): void
    {
        $teamLead = $this->makeTeamLead();
        [$lead] = $this->makeDiscrepantLead();

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/discrepancy-review", ['confirmed' => false])
            ->assertOk()
            ->assertJsonPath('data.information_discrepancy_status', 'rejected')
            ->assertJsonPath('data.can_review_discrepancy', false);

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/discrepancy-review", ['confirmed' => true])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'already_reviewed');

        $lead->refresh();
        $this->assertSame('rejected', $lead->information_discrepancy_status);
        $this->assertFalse($lead->information_discrepancy);
    }

    public function test_update_customer_requires_confirmed_discrepancy(): void
    {
        $teamLead = $this->makeTeamLead();
        [$lead, $city] = $this->makeDiscrepantLead();

        $this->actingAs($teamLead, 'admin-api')
            ->putJson("/admin/leads/{$lead->id}/discrepancy-customer", $this->updatePayload($city))
            ->assertForbidden();

        // sady: بررسی و ویرایش مغایرت در مراحل دیگر (نه فقط Funnel 3) هم مجاز است
        $lead->update(['stage' => 'funnel_4']);

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/discrepancy-review", ['confirmed' => true])
            ->assertOk();

        $this->actingAs($teamLead, 'admin-api')
            ->putJson("/admin/leads/{$lead->id}/discrepancy-customer", $this->updatePayload($city))
            ->assertOk();
    }

    public function test_legal_name_and_organization_name_fields_are_rejected(): void
    {
        $teamLead = $this->makeTeamLead();
        [$lead, $city] = $this->makeDiscrepantLead();
        $lead->update(['information_discrepancy_status' => Lead::DISCREPANCY_STATUS_CONFIRMED]);

        $this->actingAs($teamLead, 'admin-api')
            ->putJson("/admin/leads/{$lead->id}/discrepancy-customer", array_merge(
                $this->updatePayload($city),
                ['legal_name' => 'نام حقوقی جدید', 'organization_name' => 'نام سازمان'],
            ))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['legal_name', 'organization_name']);
    }

    public function test_team_lead_can_correct_trade_name_and_unit_in_place(): void
    {
        $teamLead = $this->makeTeamLead();
        [$lead, $city] = $this->makeDiscrepantLead();
        $lead->update(['information_discrepancy_status' => Lead::DISCREPANCY_STATUS_CONFIRMED]);

        $this->actingAs($teamLead, 'admin-api')
            ->putJson("/admin/leads/{$lead->id}/discrepancy-customer", array_merge(
                $this->updatePayload($city),
                ['trade_name' => 'نام تجاری جدید', 'organizational_unit' => 'sales'],
            ))
            ->assertOk();

        $customer = $lead->customer->fresh();
        $this->assertSame('شرکت قدیمی', $customer->legal_name);
        $this->assertSame('نام تجاری جدید', $customer->trade_name);
        $this->assertSame('sales', $lead->customerUser->fresh()->organizational_unit);
    }

    public function test_team_lead_can_update_customer_after_confirming_discrepancy(): void
    {
        $teamLead = $this->makeTeamLead();
        [$lead, $city] = $this->makeDiscrepantLead();
        $lead->update(['information_discrepancy_status' => Lead::DISCREPANCY_STATUS_CONFIRMED]);

        $this->actingAs($teamLead, 'admin-api')
            ->putJson("/admin/leads/{$lead->id}/discrepancy-customer", $this->updatePayload($city))
            ->assertOk()
            ->assertJsonPath('data.information_discrepancy_status', 'confirmed')
            ->assertJsonPath('data.can_edit_discrepancy_customer', false)
            ->assertJsonPath('data.order_size', 'small')
            ->assertJsonPath('data.connection_type', 'customer_site');

        // sady: بعد از ثبت اولین اصلاحات، ویرایش مجدد مجاز نیست
        $this->actingAs($teamLead, 'admin-api')
            ->putJson("/admin/leads/{$lead->id}/discrepancy-customer", $this->updatePayload($city))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'discrepancy_already_corrected');

        $lead->refresh();
        $customer = $lead->customer->fresh();
        $contactUser = $lead->customerUser->user->fresh();

        $this->assertSame('نام', $contactUser->first_name);
        $this->assertSame('جدید رابط', $contactUser->last_name);
        $this->assertSame('09121112233', $contactUser->phone_number);
        $this->assertSame('new-contact@example.com', $contactUser->email);
        $this->assertSame('manager', $lead->customerUser->fresh()->organizational_position);

        $this->assertSame('it_tech', $customer->industry);
        $this->assertSame(250, $customer->number_of_employees);
        $this->assertSame('new-org@example.com', $customer->email);
        $this->assertSame('آدرس جدید', $customer->addresses()->where('is_default', true)->value('address_detail'));

        // Locked fields must remain untouched.
        $this->assertSame('شرکت قدیمی', $customer->legal_name);
        $this->assertSame('نام تجاری قدیمی', $customer->trade_name);
        $this->assertSame('marketing', $lead->customerUser->fresh()->organizational_unit);

        $this->assertSame('small', $lead->order_size);
        $this->assertSame('no_budget_curiosity', $lead->purchase_intent);
        $this->assertSame('عنوان اصلاح‌شده', $lead->request_title);
        $this->assertSame('customer_site', $lead->connection_type);
        $this->assertSame('آدرس محل مشتری جدید', $lead->customer_site_address);
        $this->assertNotNull($lead->information_discrepancy_corrected_at);
        $this->assertSame((new LeadScoreCalculator)->score($lead), $lead->score);
    }

    public function test_update_customer_note_lists_old_scoring_values_and_previous_score(): void
    {
        $teamLead = $this->makeTeamLead();
        [$lead, $city] = $this->makeDiscrepantLead();
        $lead->update([
            'information_discrepancy_status' => Lead::DISCREPANCY_STATUS_CONFIRMED,
            'score' => 42,
        ]);

        $this->actingAs($teamLead, 'admin-api')
            ->putJson("/admin/leads/{$lead->id}/discrepancy-customer", $this->updatePayload($city))
            ->assertOk();

        $body = $lead->notes()->latest('id')->firstOrFail()->body;

        $this->assertStringContainsString('اطلاعات مشتری در پی تأیید مغایرت توسط تیم لید مارکتینگ اصلاح شد.', $body);
        $this->assertStringContainsString('حوزه کاری این بود: '.LeadOptions::label('industry', 'fmcg'), $body);
        $this->assertStringContainsString('سمت سازمانی این بود: '.LeadOptions::label('organizational_position', 'expert'), $body);
        $this->assertStringContainsString('اندازه سفارش این بود: '.LeadOptions::label('order_size', 'medium'), $body);
        $this->assertStringContainsString('قصد خرید این بود: '.LeadOptions::label('purchase_intent', 'research_comparison'), $body);
        $this->assertStringContainsString('امتیاز لید این بود: 42', $body);
        $this->assertStringNotContainsString('نوع لید این بود', $body);
        $this->assertStringNotContainsString('واحد سازمانی این بود', $body);
    }

    public function test_update_customer_note_includes_other_scored_dropdowns_only_when_enabled(): void
    {
        $teamLead = $this->makeTeamLead();
        [$lead, $city] = $this->makeDiscrepantLead();
        $lead->update([
            'information_discrepancy_status' => Lead::DISCREPANCY_STATUS_CONFIRMED,
            'score' => 10,
            'lead_type' => 'push',
            'interaction_type' => 'phone',
            'purchase_intent' => null,
        ]);

        app(AppSettings::class)->set('marketing.dropdowns', [
            'lead_type' => ['scored' => true, 'coefficient' => 1, 'allows_other' => false, 'other_score' => null],
        ]);

        $this->actingAs($teamLead, 'admin-api')
            ->putJson("/admin/leads/{$lead->id}/discrepancy-customer", $this->updatePayload($city))
            ->assertOk();

        $body = $lead->notes()->latest('id')->firstOrFail()->body;

        $this->assertStringContainsString('نوع لید این بود: '.LeadOptions::label('lead_type', 'push'), $body);
        $this->assertStringNotContainsString('نوع تعامل این بود', $body);
        $this->assertStringNotContainsString('قصد خرید این بود', $body);
        $this->assertStringContainsString('امتیاز لید این بود: 10', $body);
    }

    public function test_funnel_3_save_cannot_overwrite_reviewed_discrepancy(): void
    {
        $negotiator = $this->makeNegotiator();
        [$lead] = $this->makeDiscrepantLead();
        $lead->update([
            'admin_id' => $negotiator->id,
            'information_discrepancy_status' => Lead::DISCREPANCY_STATUS_CONFIRMED,
        ]);

        $payload = [
            'information_discrepancy' => false,
            'information_discrepancy_notes' => null,
            'purchase_volume' => 10,
            'total_budget' => 1000000,
        ];

        // sady: تأیید بدون ذخیره اصلاحات هنوز قفل است
        $this->actingAs($negotiator, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/advance", $payload)
            ->assertOk();

        $lead->refresh();
        $this->assertTrue($lead->information_discrepancy);
        $this->assertSame('confirmed', $lead->information_discrepancy_status);
        $this->assertSame('اطلاعات تماس و صنعت مشتری اشتباه است.', $lead->information_discrepancy_notes);
    }

    protected function makeSuperAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'super'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    public function test_cold_pool_lead_with_unresolved_discrepancy_is_not_locked(): void
    {
        $teamLead = $this->makeTeamLead();
        [$lead, $city] = $this->makeDiscrepantLead('cold_pool');

        // sady: unresolved discrepancy no longer locks workflow actions.
        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/send-to-death-pool")
            ->assertOk()
            ->assertJsonPath('data.stage', 'death_pool');

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/return-to-cold-pool")
            ->assertOk()
            ->assertJsonPath('data.stage', 'cold_pool');

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/advance", [])
            ->assertOk();

        // sady: ثبت یادداشت آزاد است
        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/notes", ['body' => 'یادداشت تست قفل'])
            ->assertOk();

        // sady: تأیید مغایرت روی لید استخر سرد، لید را به استخر مرگ با قابلیت برگشت منتقل می‌کند
        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/discrepancy-review", ['confirmed' => true])
            ->assertOk()
            ->assertJsonPath('data.information_discrepancy_status', 'confirmed')
            ->assertJsonPath('data.stage', 'death_pool')
            ->assertJsonPath('data.death_pool_permanent', false);

        // sady: ذخیره اصلاحات در استخر مرگ لید را در همان‌جا نگه می‌دارد و دائمی نمی‌شود
        $this->actingAs($teamLead, 'admin-api')
            ->putJson("/admin/leads/{$lead->id}/discrepancy-customer", $this->updatePayload($city))
            ->assertOk()
            ->assertJsonPath('data.stage', 'death_pool')
            ->assertJsonPath('data.death_pool_permanent', false);

        $lead->refresh();
        $this->assertNotNull($lead->information_discrepancy_corrected_at);
        $this->assertSame('death_pool', $lead->stage?->value);
        $this->assertFalse($lead->death_pool_permanent);
        $this->assertSame(0, $lead->salesMeetings()->count());

        // sady: چون دائمی نشده، بازگشت به استخر سرد مجاز است
        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/return-to-cold-pool")
            ->assertOk()
            ->assertJsonPath('data.stage', 'cold_pool');
    }

    public function test_rejecting_discrepancy_removes_tag_and_unlocks_lead(): void
    {
        $teamLead = $this->makeTeamLead();
        [$lead] = $this->makeDiscrepantLead('cold_pool');

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/discrepancy-review", ['confirmed' => false])
            ->assertOk();

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/send-to-death-pool")
            ->assertOk()
            ->assertJsonPath('data.stage', 'death_pool')
            ->assertJsonPath('data.death_pool_permanent', false);
    }

    public function test_registering_discrepancy_notifies_marketing_team_leads_once(): void
    {
        $teamLead = $this->makeTeamLead();
        $negotiator = $this->makeNegotiator();
        [$lead] = $this->makeDiscrepantLead();
        $lead->update([
            'admin_id' => $negotiator->id,
            'information_discrepancy' => false,
            'information_discrepancy_notes' => null,
            'information_gate_completed_at' => null,
            'information_discrepancy_status' => null,
        ]);

        $this->actingAs($negotiator, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/information-gate", [
                'information_discrepancy' => true,
                'information_discrepancy_notes' => 'نام شرکت با اطلاعات ثبت‌شده مغایرت دارد.',
            ])
            ->assertOk();

        $notification = $teamLead->notifications()->firstOrFail();
        $this->assertSame('lead_discrepancy_registered', $notification->data['context']['key']);
        $this->assertSame(1, $teamLead->notifications()->count());
        $this->assertSame(0, $negotiator->notifications()->count());

        // A repeated Funnel 3 save must not notify the team lead again.
        $this->actingAs($negotiator, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/advance", [
                'information_discrepancy' => true,
                'information_discrepancy_notes' => 'نام شرکت با اطلاعات ثبت‌شده مغایرت دارد.',
                'purchase_volume' => 10,
                'total_budget' => 1000000,
            ])
            ->assertOk();

        $this->assertSame(1, $teamLead->notifications()->count());
    }

    public function test_discrepancy_registered_notification_follows_setting(): void
    {
        $teamLead = $this->makeTeamLead();
        $negotiator = $this->makeNegotiator();
        [$lead] = $this->makeDiscrepantLead();
        $lead->update([
            'admin_id' => $negotiator->id,
            'information_discrepancy' => false,
            'information_discrepancy_notes' => null,
            'information_gate_completed_at' => null,
            'information_discrepancy_status' => null,
        ]);

        app(NotificationSettings::class)->update('lead_discrepancy_registered', false);

        $this->actingAs($negotiator, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/information-gate", [
                'information_discrepancy' => true,
                'information_discrepancy_notes' => 'نام شرکت مغایرت دارد.',
            ])
            ->assertOk();

        $this->assertSame(0, $teamLead->notifications()->count());
    }

    public function test_reviewing_discrepancy_notifies_sales_expert_and_sales_manager(): void
    {
        $teamLead = $this->makeTeamLead();
        $negotiator = $this->makeNegotiator();
        $salesManager = $this->makeSalesManager();
        [$lead] = $this->makeDiscrepantLead();
        $lead->update(['admin_id' => $negotiator->id]);

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/discrepancy-review", ['confirmed' => true])
            ->assertOk();

        $expertNotification = $negotiator->notifications()->firstOrFail();
        $this->assertSame('lead_discrepancy_reviewed', $expertNotification->data['context']['key']);
        $this->assertSame('accepted', $expertNotification->data['context']['result']);
        $this->assertSame($lead->id, $expertNotification->data['context']['lead_id']);
        $this->assertSame($teamLead->id, $expertNotification->data['context']['reviewer_id']);

        $managerNotification = $salesManager->notifications()->firstOrFail();
        $this->assertSame('lead_discrepancy_reviewed', $managerNotification->data['context']['key']);
        $this->assertSame('accepted', $managerNotification->data['context']['result']);

        $this->assertSame(0, $teamLead->notifications()->count());
    }

    public function test_rejecting_discrepancy_notifies_sales_expert_after_assignment_release_is_safe(): void
    {
        $teamLead = $this->makeTeamLead();
        $negotiator = $this->makeNegotiator();
        $salesManager = $this->makeSalesManager();
        [$lead] = $this->makeDiscrepantLead('cold_pool');
        $lead->update([
            'admin_id' => $negotiator->id,
            'cold_pool_source' => 'sales',
            'information_discrepancy_status' => null,
        ]);
        $lead->assignments()->create([
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'admin_id' => $negotiator->id,
            'role' => 'negotiator',
            'stage' => 'cold_pool',
            'assigned_at' => now(),
        ]);

        $this->actingAs($teamLead, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/discrepancy-review", ['confirmed' => false])
            ->assertOk();

        $this->assertSame('rejected', $negotiator->notifications()->firstOrFail()->data['context']['result']);
        $this->assertSame('rejected', $salesManager->notifications()->firstOrFail()->data['context']['result']);
    }

    public function test_leads_with_unresolved_discrepancy_are_eligible_for_random_sales_requests(): void
    {
        $superAdmin = $this->makeSuperAdmin();
        [$discrepant] = $this->makeDiscrepantLead();
        $discrepant->update(['admin_id' => null, 'stage' => 'funnel_3']);

        $this->actingAs($superAdmin, 'admin-api')
            ->getJson('/admin/sales/request/brief')
            ->assertOk()
            ->assertJsonPath('data.lead_id', $discrepant->id);

        $this->actingAs($superAdmin, 'admin-api')
            ->postJson('/admin/sales/request', ['lead_id' => $discrepant->id])
            ->assertOk()
            ->assertJsonPath('data.id', $discrepant->id)
            ->assertJsonPath('data.admin_id', $superAdmin->id);
    }
}
