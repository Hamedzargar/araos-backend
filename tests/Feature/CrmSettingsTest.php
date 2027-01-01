<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\City;
use App\Models\CrmDataRule;
use App\Models\CrmQualificationQuestion;
use App\Models\CrmSlaStage;
use App\Models\InputSource;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\State;
use Database\Seeders\CitySeeder;
use Database\Seeders\StateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CrmSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Actor',
            'last_name' => 'Admin',
            'email' => 'actor@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    public function test_sla_stages_index_and_update(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $stage = CrmSlaStage::create([
            'name' => 'فانل ۱',
            'key' => 'funnel_1',
            'deadline_hours' => 24,
            'warning_percent' => 75,
        ]);

        $response = $this->getJson('/admin/crm/settings/sla-stages')->assertOk();
        $row = collect($response->json('data'))->firstWhere('key', 'funnel_1');
        $this->assertNotNull($row);
        $this->assertSame(24, $row['deadline_hours']);

        $this->putJson("/admin/crm/settings/sla-stages/{$stage->id}", ['deadline_hours' => 48])
            ->assertOk()
            ->assertJsonPath('data.deadline_hours', 48);

        $this->assertDatabaseHas('crm_sla_stages', ['id' => $stage->id, 'deadline_hours' => 48]);
    }

    public function test_sla_stage_accepts_fractional_deadline_hours(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $stage = CrmSlaStage::create([
            'name' => 'قیف ۲-۱',
            'key' => 'funnel_2_1',
            'deadline_hours' => 24,
            'warning_percent' => 75,
        ]);

        $this->putJson("/admin/crm/settings/sla-stages/{$stage->id}", ['deadline_hours' => 0.1])
            ->assertOk()
            ->assertJsonPath('data.deadline_hours', 0.1);

        $this->putJson("/admin/crm/settings/sla-stages/{$stage->id}", ['deadline_hours' => 0.01])
            ->assertOk()
            ->assertJsonPath('data.deadline_hours', 0.01);

        $this->assertEquals(0.01, (float) $stage->fresh()->deadline_hours);

        // Whole numbers still come back as integers.
        $this->putJson("/admin/crm/settings/sla-stages/{$stage->id}", ['deadline_hours' => 24])
            ->assertOk()
            ->assertJsonPath('data.deadline_hours', 24);

        $this->putJson("/admin/crm/settings/sla-stages/{$stage->id}", ['deadline_hours' => 0])
            ->assertStatus(422)
            ->assertJsonValidationErrors('deadline_hours');

        $this->putJson("/admin/crm/settings/sla-stages/{$stage->id}", ['deadline_hours' => 1.12345])
            ->assertStatus(422)
            ->assertJsonValidationErrors('deadline_hours');

        $this->putJson("/admin/crm/settings/sla-stages/{$stage->id}", ['deadline_hours' => 'soon'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('deadline_hours');
    }

    public function test_updating_sla_stage_does_not_change_existing_assignment_deadlines(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        $stage = CrmSlaStage::create([
            'name' => 'قیف ۲-۱',
            'key' => 'funnel_2_1',
            'deadline_hours' => 24,
            'warning_percent' => 75,
        ]);

        $assignments = collect(['prospector', 'team_lead', 'crm_specialist', 'negotiator'])
            ->map(function (string $role) use ($admin) {
                $lead = Lead::create([
                    'stage' => 'funnel_2_1',
                    'pool' => 'second_pool',
                    'admin_id' => $admin->id,
                ]);

                return LeadAssignment::create([
                    'lead_id' => $lead->id,
                    'admin_id' => $admin->id,
                    'role' => $role,
                    'stage' => 'funnel_2_1',
                    'assigned_at' => now()->subHours(10),
                    'deadline' => now()->addHours(3),
                    'sla_minutes' => 24 * 60,
                ]);
            })
            ->map(fn (LeadAssignment $assignment) => [
                'assignment' => $assignment,
                'deadline' => $assignment->fresh()->deadline->toDateTimeString(),
            ]);

        $this->putJson("/admin/crm/settings/sla-stages/{$stage->id}", ['deadline_hours' => 1])
            ->assertOk()
            ->assertJsonPath('data.deadline_hours', 1);

        foreach ($assignments as $row) {
            $fresh = $row['assignment']->fresh();
            $this->assertSame($row['deadline'], $fresh->deadline->toDateTimeString());
            $this->assertSame(24 * 60, $fresh->sla_minutes);
        }
    }

    public function test_data_rules_index_and_update(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $rule = CrmDataRule::create(['name' => 'یکتایی نام حقوقی', 'key' => 'legal_name', 'is_active' => true]);

        $this->getJson('/admin/crm/settings/data-rules')
            ->assertOk()
            ->assertJsonPath('data.0.key', 'legal_name');

        $this->putJson("/admin/crm/settings/data-rules/{$rule->id}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
    }

    public function test_qualification_questions_crud(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/crm/settings/qualification-questions', [
            'question' => 'سوال تست',
            'description' => 'توضیح',
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.question', 'سوال تست');

        $question = CrmQualificationQuestion::firstOrFail();

        $this->putJson("/admin/crm/settings/qualification-questions/{$question->id}", [
            'question' => 'سوال ویرایش‌شده',
        ])->assertOk()->assertJsonPath('data.question', 'سوال ویرایش‌شده');

        $this->deleteJson("/admin/crm/settings/qualification-questions/{$question->id}")->assertNoContent();
        $this->assertDatabaseMissing('crm_qualification_questions', ['id' => $question->id]);
    }

    public function test_input_sources_crud(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/input-sources', [
            'name' => 'اینستاگرام',
            'description' => 'شبکه اجتماعی',
            'is_active' => true,
        ])->assertCreated()->assertJsonPath('data.name', 'اینستاگرام');

        $source = InputSource::firstOrFail();

        $this->getJson('/admin/input-sources')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'اینستاگرام')
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'total']]);

        $this->putJson("/admin/input-sources/{$source->id}", ['name' => 'اینستاگرام ۲'])
            ->assertOk()
            ->assertJsonPath('data.name', 'اینستاگرام ۲');

        $this->deleteJson("/admin/input-sources/{$source->id}")->assertNoContent();
        $this->assertDatabaseMissing('input_sources', ['id' => $source->id]);
    }

    public function test_states_and_cities_endpoints(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $state = State::create(['name' => 'تهران']);
        City::create(['state_id' => $state->id, 'name' => 'تهران']);

        $this->getJson('/admin/states')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'تهران');

        $this->getJson("/admin/cities?state_id={$state->id}")
            ->assertOk()
            ->assertJsonPath('data.0.name', 'تهران')
            ->assertJsonPath('data.0.state_id', $state->id);
    }

    public function test_state_and_city_seeders_load_csv(): void
    {
        $this->seed(StateSeeder::class);
        $this->seed(CitySeeder::class);

        $this->assertGreaterThan(0, State::count());
        $this->assertGreaterThan(0, City::count());

        $first = State::orderBy('id')->firstOrFail();
        $this->assertFalse(str_starts_with($first->name, "\xEF\xBB\xBF"));
    }
}
