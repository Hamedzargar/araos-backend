<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\InputSource;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MarketingPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(string $email, array $permissions = [], bool $active = true): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => $email,
            'password' => bcrypt('password'),
            'is_active' => $active,
        ]);

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'admin-api',
            ]);
            $admin->givePermissionTo($permission);
        }

        return $admin;
    }

    protected function makeLead(string $stage, ?int $adminId = null, array $overrides = []): Lead
    {
        $customer = Customer::create(['legal_name' => 'Company '.Str::random(6)]);
        $user = User::create([
            'first_name' => 'Contact',
            'last_name' => 'Person',
            'phone_number' => '09'.random_int(100000000, 999999999),
            'email' => 'contact'.Str::random(6).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $contact = $customer->customerUsers()->create([
            'user_id' => $user->id,
            'organizational_unit' => 'marketing',
            'is_default' => true,
        ]);

        return Lead::create(array_merge([
            'customer_id' => $customer->id,
            'customer_user_id' => $contact->id,
            'stage' => $stage,
            'admin_id' => $adminId,
        ], $overrides));
    }

    protected function leadPayload(InputSource $source): array
    {
        return [
            'trade_name' => 'Company '.Str::random(6),
            'organizational_unit' => 'marketing',
            'full_name' => 'Contact Person',
            'phone' => '0912'.random_int(1000000, 9999999),
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ];
    }

    protected function makeXlsx(string $sourceName, string $tradeName, string $phone): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            'trade_name',
            'organizational_unit',
            'full_name',
            'phone',
            'lead_type',
            'interaction_type',
            'input_source',
            'note',
            'referrer_name',
            'referrer_phone',
            'other_channel_name',
        ], null, 'A1');
        $sheet->fromArray([
            [$tradeName, 'marketing', 'Contact Person', $phone, 'pull', 'phone', $sourceName, null, null, null, null],
        ], null, 'A2');

        $path = tempnam(sys_get_temp_dir(), 'lead_import_test_');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return new UploadedFile(
            $path,
            'leads.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    public function test_marketing_settings_permissions_gate_input_sources_and_lead_categories(): void
    {
        $viewer = $this->makeAdmin('settings-viewer@example.com', ['marketing.settings.view']);
        $this->actingAs($viewer, 'admin-api');

        $this->getJson('/admin/input-sources')->assertOk();
        $this->getJson('/admin/lead-categories')->assertOk();
        $this->postJson('/admin/input-sources', ['name' => 'Blocked'])->assertForbidden();
        $this->postJson('/admin/lead-categories', ['name' => 'Blocked'])->assertForbidden();

        $manager = $this->makeAdmin('settings-manager@example.com', ['marketing.settings.manage']);
        $this->actingAs($manager, 'admin-api');

        $this->postJson('/admin/input-sources', ['name' => 'Source'])->assertCreated();
        $this->postJson('/admin/lead-categories', ['name' => 'Category'])->assertCreated();
    }

    public function test_showroom_slots_permissions_are_separate_from_weekly_hours(): void
    {
        $showroomViewer = $this->makeAdmin('showroom-viewer@example.com', ['marketing.showroom.view']);
        $this->actingAs($showroomViewer, 'admin-api');

        $this->getJson('/admin/showroom/weekly-hours')->assertOk();
        $this->getJson('/admin/showroom-slots')->assertForbidden();

        $slotViewer = $this->makeAdmin('slot-viewer@example.com', ['marketing.showroom-slots.view']);
        $this->actingAs($slotViewer, 'admin-api');

        $this->getJson('/admin/showroom-slots')->assertOk();
        $this->getJson('/admin/showroom/weekly-hours')->assertForbidden();

        $slotManager = $this->makeAdmin('slot-manager@example.com', ['marketing.showroom-slots.manage']);
        $this->actingAs($slotManager, 'admin-api');

        $this->postJson('/admin/showroom-slots', [
            'date' => '1405/01/01',
            'start_time' => '09:00',
            'end_time' => '10:00',
        ])->assertOk();
        $this->putJson('/admin/showroom/weekly-hours', [
            'days' => [
                ['weekday' => 0, 'is_open' => true, 'start_time' => '09:00', 'end_time' => '10:00'],
            ],
        ])->assertForbidden();

        $showroomManager = $this->makeAdmin('showroom-manager@example.com', ['marketing.showroom.manage']);
        $this->actingAs($showroomManager, 'admin-api');

        $this->putJson('/admin/showroom/weekly-hours', [
            'days' => [
                ['weekday' => 0, 'is_open' => true, 'start_time' => '09:00', 'end_time' => '10:00'],
            ],
        ])->assertOk();
        $this->postJson('/admin/showroom-slots', [
            'date' => '1405/01/02',
            'start_time' => '09:00',
            'end_time' => '10:00',
        ])->assertForbidden();
    }

    public function test_pool_permissions_gate_pool_listing_and_actions(): void
    {
        $viewer = $this->makeAdmin('pool-viewer@example.com', ['marketing.leads.pools.view']);
        $cold = $this->makeLead('cold_pool');
        $death = $this->makeLead('death_pool');
        $lead = $this->makeLead('lead');
        $funnel = $this->makeLead('funnel_1_1');

        $this->actingAs($viewer, 'admin-api');

        $ids = collect($this->getJson('/admin/leads?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($cold->id));
        $this->assertFalse($ids->contains($death->id));
        $this->assertTrue($ids->contains($lead->id));
        $this->assertFalse($ids->contains($funnel->id));

        $this->getJson('/admin/leads/pool-stats?pool=cold_pool')->assertOk();
        $this->postJson("/admin/leads/{$cold->id}/return-to-pool")->assertForbidden();

        $manager = $this->makeAdmin('pool-manager@example.com', ['marketing.leads.pools.manage']);
        $this->actingAs($manager, 'admin-api');

        $this->postJson("/admin/leads/{$cold->id}/return-to-pool")
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_1_1');

        // sady: مدیر مارکتینگ به استخر مرگ دسترسی ندارد
        $this->getJson("/admin/leads/{$death->id}")->assertForbidden();
        $this->postJson("/admin/leads/{$death->id}/return-to-cold-pool")->assertForbidden();
        $this->postJson("/admin/leads/{$death->id}/revive", [])->assertForbidden();

        $deathManager = $this->makeAdmin('death-manager@example.com', ['marketing.leads.death-pool.manage']);
        $this->actingAs($deathManager, 'admin-api');

        // sady: لید استخر مرگ قابل احیا به قیف نیست
        $this->postJson("/admin/leads/{$death->id}/revive", [])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'lead_death_pool_not_revivable');

        $this->postJson("/admin/leads/{$death->id}/return-to-cold-pool")
            ->assertOk()
            ->assertJsonPath('data.stage', 'cold_pool')
            ->assertJsonPath('data.cold_pool_source', 'marketing');
    }

    public function test_prospector_form_create_assigns_self_and_head_manager_create_unassigned(): void
    {
        $source = InputSource::create(['name' => 'Source '.Str::random(5), 'is_active' => true]);

        $prospector = $this->makeAdmin('prospector-create@example.com', ['marketing.leads.prospector']);
        $this->actingAs($prospector, 'admin-api');

        $this->postJson('/admin/leads', $this->leadPayload($source))
            ->assertOk()
            ->assertJsonPath('data.admin_id', $prospector->id);

        $this->assertSame($prospector->id, Lead::latest('id')->firstOrFail()->admin_id);

        $head = $this->makeAdmin('head-create@example.com', ['marketing.leads.prospector-head']);
        $this->actingAs($head, 'admin-api');

        $this->postJson('/admin/leads', $this->leadPayload($source))
            ->assertOk()
            ->assertJsonPath('data.admin_id', null);

        $this->assertNull(Lead::latest('id')->firstOrFail()->admin_id);

        $manager = $this->makeAdmin('manager-create@example.com', ['marketing.leads.prospector-manager']);
        $this->actingAs($manager, 'admin-api');

        $this->postJson('/admin/leads', $this->leadPayload($source))
            ->assertOk()
            ->assertJsonPath('data.admin_id', null);

        $this->assertNull(Lead::latest('id')->firstOrFail()->admin_id);
    }

    public function test_upload_permissions(): void
    {
        $source = InputSource::create(['name' => 'Source '.Str::random(5), 'is_active' => true]);

        $prospector = $this->makeAdmin('prospector-upload@example.com', ['marketing.leads.prospector']);
        $this->actingAs($prospector, 'admin-api');

        $this->get('/admin/leads/import/template')->assertForbidden();
        $this->post('/admin/leads/import', [
            'file' => $this->makeXlsx($source->name, 'Import Co 1', '09120000001'),
        ])->assertForbidden();

        $prospectorWithCreate = $this->makeAdmin('prospector-create-upload@example.com', [
            'marketing.leads.manage',
            'marketing.leads.prospector',
        ]);
        $this->actingAs($prospectorWithCreate, 'admin-api');

        $this->post('/admin/leads/import', [
            'file' => $this->makeXlsx($source->name, 'Import Co 2', '09120000002'),
        ])->assertForbidden();

        $head = $this->makeAdmin('head-upload@example.com', ['marketing.leads.prospector-head']);
        $this->actingAs($head, 'admin-api');

        $this->get('/admin/leads/import/template')->assertOk();
        $this->post('/admin/leads/import', [
            'file' => $this->makeXlsx($source->name, 'Import Co 3', '09120000003'),
        ])->assertOk()->assertJsonPath('data.created', 1);
        $this->assertNull(Lead::latest('id')->firstOrFail()->admin_id);

        $manager = $this->makeAdmin('manager-upload@example.com', ['marketing.leads.prospector-manager']);
        $this->actingAs($manager, 'admin-api');

        $this->get('/admin/leads/import/template')->assertOk();
        $this->post('/admin/leads/import', [
            'file' => $this->makeXlsx($source->name, 'Import Co 4', '09120000004'),
        ])->assertOk()->assertJsonPath('data.created', 1);
        $this->assertNull(Lead::latest('id')->firstOrFail()->admin_id);
    }

    public function test_cartable_visibility_and_manage_own(): void
    {
        $prospector = $this->makeAdmin('prospector-cart@example.com', ['marketing.leads.prospector']);
        $head = $this->makeAdmin('head-cart@example.com', ['marketing.leads.prospector-head']);
        $manager = $this->makeAdmin('manager-cart@example.com', ['marketing.leads.prospector-manager']);
        $other = $this->makeAdmin('other-cart@example.com', ['marketing.leads.prospector']);

        $own = $this->makeLead('funnel_2_1', $prospector->id);
        $otherLead = $this->makeLead('funnel_2_1', $other->id);
        $unassigned = $this->makeLead('funnel_1_1');
        $managerLead = $this->makeLead('funnel_2_1', $manager->id);
        $headLead = $this->makeLead('funnel_2_1', $head->id);

        $this->actingAs($prospector, 'admin-api');

        $response = $this->getJson('/admin/leads/my')->assertOk();
        $response->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
        $row = collect($response->json('data'))->firstWhere('id', $own->id);
        $this->assertFalse($row['can_take']);
        $this->assertFalse($row['can_assign']);
        $this->assertTrue($row['can_manage']);

        $this->putJson("/admin/leads/{$own->id}", ['request_title' => 'Updated'])->assertOk();
        $this->putJson("/admin/leads/{$otherLead->id}", ['request_title' => 'Updated'])->assertForbidden();

        $this->actingAs($head, 'admin-api');

        $response = $this->getJson('/admin/leads/my')->assertOk();
        $response->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $headLead->id);
        $headOwn = $response->json('data.0');
        $this->assertFalse($headOwn['can_take']);
        $this->assertTrue($headOwn['can_assign']);
        $this->assertTrue($headOwn['can_manage']);

        $rows = collect($this->getJson('/admin/leads?per_page=100')->assertOk()->json('data'))->keyBy('id');
        $this->assertTrue($rows[$otherLead->id]['can_take']);
        $this->assertTrue($rows[$otherLead->id]['can_assign']);
        $this->assertFalse($rows[$otherLead->id]['can_manage']);
        $this->assertTrue($rows[$own->id]['can_take']);
        $this->assertTrue($rows[$own->id]['can_assign']);
        $this->assertFalse($rows[$own->id]['can_manage']);
        $this->assertFalse($rows[$headLead->id]['can_take']);
        $this->assertTrue($rows[$headLead->id]['can_assign']);
        $this->assertTrue($rows[$headLead->id]['can_manage']);
        $this->assertTrue($rows[$unassigned->id]['can_take']);
        $this->assertTrue($rows[$unassigned->id]['can_assign']);
        $this->assertFalse($rows[$unassigned->id]['can_manage']);

        $this->putJson("/admin/leads/{$headLead->id}", ['request_title' => 'Updated'])->assertOk();
        $this->putJson("/admin/leads/{$otherLead->id}", ['request_title' => 'Updated'])->assertForbidden();

        $this->actingAs($manager, 'admin-api');

        $response = $this->getJson('/admin/leads/my')->assertOk();
        $response->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $managerLead->id);
        $managerOwn = $response->json('data.0');
        $this->assertFalse($managerOwn['can_take']);
        $this->assertTrue($managerOwn['can_assign']);
        $this->assertTrue($managerOwn['can_manage']);

        $rows = collect($this->getJson('/admin/leads?per_page=100')->assertOk()->json('data'))->keyBy('id');
        $this->assertFalse($rows[$otherLead->id]['can_take']);
        $this->assertTrue($rows[$otherLead->id]['can_assign']);
        $this->assertFalse($rows[$otherLead->id]['can_manage']);
        $this->assertFalse($rows[$managerLead->id]['can_take']);
        $this->assertTrue($rows[$managerLead->id]['can_assign']);
        $this->assertTrue($rows[$managerLead->id]['can_manage']);
        $this->assertFalse($rows[$unassigned->id]['can_take']);
        $this->assertTrue($rows[$unassigned->id]['can_assign']);
        $this->assertFalse($rows[$unassigned->id]['can_manage']);

        $this->putJson("/admin/leads/{$managerLead->id}", ['request_title' => 'Updated'])->assertOk();
        $this->putJson("/admin/leads/{$otherLead->id}", ['request_title' => 'Updated'])->assertForbidden();
    }

    public function test_head_can_take_and_assign_manager_can_only_assign(): void
    {
        $head = $this->makeAdmin('head-take@example.com', ['marketing.leads.prospector-head']);
        $manager = $this->makeAdmin('manager-assign@example.com', ['marketing.leads.prospector-manager']);
        $prospector = $this->makeAdmin('prospector-assign@example.com', ['marketing.leads.prospector']);
        $other = $this->makeAdmin('other-take@example.com', ['marketing.leads.prospector']);
        $lead = $this->makeLead('funnel_2_1', $other->id);

        $this->actingAs($head, 'admin-api');

        $this->postJson("/admin/leads/{$lead->id}/take")
            ->assertOk()
            ->assertJsonPath('data.admin_id', $head->id);
        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'admin_id' => $head->id]);
        $this->postJson("/admin/leads/{$lead->id}/take")->assertForbidden();

        $this->actingAs($manager, 'admin-api');

        $this->postJson("/admin/leads/{$lead->id}/take")->assertForbidden();
        $this->putJson("/admin/leads/{$lead->id}/assignee", ['assigned_admin_id' => $prospector->id])
            ->assertOk()
            ->assertJsonPath('data.admin_id', $prospector->id);
        $this->putJson("/admin/leads/{$lead->id}/assignee", ['assigned_admin_id' => $manager->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('assigned_admin_id');

        $this->actingAs($head, 'admin-api');

        $this->putJson("/admin/leads/{$lead->id}/assignee", ['assigned_admin_id' => $head->id])
            ->assertOk()
            ->assertJsonPath('data.admin_id', $head->id);
        $this->putJson("/admin/leads/{$lead->id}/assignee", ['assigned_admin_id' => $manager->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('assigned_admin_id');

        $this->actingAs($prospector, 'admin-api');

        $this->putJson("/admin/leads/{$lead->id}/assignee", ['assigned_admin_id' => $prospector->id])
            ->assertForbidden();
    }

    public function test_assignable_prospector_picker_lists_prospectors_and_heads_only(): void
    {
        $actor = $this->makeAdmin('picker@example.com', ['admins.view']);
        $prospector = $this->makeAdmin('picker-prospector@example.com', ['marketing.leads.prospector']);
        $head = $this->makeAdmin('picker-head@example.com', ['marketing.leads.prospector-head']);
        $manager = $this->makeAdmin('picker-manager@example.com', ['marketing.leads.prospector-manager']);
        $inactive = $this->makeAdmin('picker-inactive@example.com', ['marketing.leads.prospector'], false);

        $this->actingAs($actor, 'admin-api');

        $ids = collect(
            $this->getJson('/admin/admins?lead_permission=prospector&per_page=100')
                ->assertOk()
                ->json('data')
        )->pluck('id');

        $this->assertTrue($ids->contains($prospector->id));
        $this->assertTrue($ids->contains($head->id));
        $this->assertFalse($ids->contains($manager->id));
        $this->assertFalse($ids->contains($inactive->id));
    }

    public function test_crm_origin_death_pool_is_read_only_viewable_for_marketing_and_crm(): void
    {
        $crmOwner = $this->makeAdmin('crm-death-owner@example.com', ['crm.leads.cartable.manage.own']);
        $crmManager = $this->makeAdmin('crm-death-manager@example.com', ['crm.leads.pools.view', 'crm.leads.pools.manage']);
        $marketingViewer = $this->makeAdmin('marketing-death-viewer@example.com', ['marketing.leads.view']);
        $marketingPoolViewer = $this->makeAdmin('marketing-death-pool-viewer@example.com', ['marketing.leads.pools.view']);
        $marketingTeamLead = $this->makeAdmin('marketing-death-teamlead@example.com', ['marketing.leads.death-pool.view', 'marketing.leads.death-pool.manage']);

        $crmDeath = $this->makeLead('death_pool', null, [
            'cold_pool_source' => 'crm',
            'crm_referred_at' => now(),
            'death_pool_permanent' => true,
            'admin_id' => $crmOwner->id,
            'crm_specialist_id' => $crmOwner->id,
        ]);
        $marketingDeath = $this->makeLead('death_pool', null, ['cold_pool_source' => 'marketing']);
        $crmCold = $this->makeLead('cold_pool', null, [
            'cold_pool_source' => 'crm',
            'crm_referred_at' => now(),
            'admin_id' => $crmOwner->id,
            'crm_specialist_id' => $crmOwner->id,
        ]);

        $this->actingAs($marketingViewer, 'admin-api');
        $ids = collect($this->getJson('/admin/leads?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($crmDeath->id));
        $this->assertFalse($ids->contains($marketingDeath->id));
        $this->assertFalse($ids->contains($crmCold->id));
        $this->getJson("/admin/leads/{$crmDeath->id}")->assertOk();
        $this->getJson("/admin/leads/{$marketingDeath->id}")->assertForbidden();
        $this->getJson("/admin/leads/{$crmCold->id}")->assertForbidden();
        $this->postJson("/admin/leads/{$crmDeath->id}/return-to-cold-pool")->assertForbidden();

        $this->actingAs($marketingPoolViewer, 'admin-api');
        $ids = collect($this->getJson('/admin/leads?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($crmDeath->id));
        $this->assertFalse($ids->contains($marketingDeath->id));
        $this->assertFalse($ids->contains($crmCold->id));
        $this->getJson("/admin/leads/{$crmDeath->id}")->assertOk();

        $this->actingAs($crmManager, 'admin-api');
        $ids = collect($this->getJson('/admin/leads?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($crmDeath->id));
        $this->assertTrue($ids->contains($crmCold->id));
        $this->assertFalse($ids->contains($marketingDeath->id));
        $this->getJson("/admin/leads/{$crmDeath->id}")->assertOk();
        $this->postJson("/admin/leads/{$crmDeath->id}/return-to-cold-pool")->assertForbidden();

        $this->actingAs($crmOwner, 'admin-api');
        $this->getJson("/admin/leads/{$crmDeath->id}")->assertOk();
        $this->getJson("/admin/leads/{$crmCold->id}")->assertOk();

        $otherSpecialist = $this->makeAdmin('crm-death-other@example.com', ['crm.leads.cartable.manage.own']);
        $this->actingAs($otherSpecialist, 'admin-api');
        $this->getJson("/admin/leads/{$crmDeath->id}")->assertForbidden();

        $this->actingAs($marketingTeamLead, 'admin-api');
        $this->getJson("/admin/leads/{$marketingDeath->id}")->assertOk();
        $this->getJson("/admin/leads/{$crmDeath->id}")->assertOk();
        $ids = collect($this->getJson('/admin/leads?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($marketingDeath->id));
        $this->assertTrue($ids->contains($crmDeath->id));

        $systemManager = $this->makeAdmin('system-death-viewer@example.com', [
            'marketing.leads.view',
            'marketing.leads.death-pool.view',
            'crm.leads.pools.view',
        ]);
        $this->actingAs($systemManager, 'admin-api');
        $ids = collect($this->getJson('/admin/leads?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($crmCold->id));
        $this->assertTrue($ids->contains($crmDeath->id));
        $this->assertTrue($ids->contains($marketingDeath->id));
    }
}
