<?php

namespace Tests\Feature;

use App\Enums\LeadLevel;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\InputSource;
use App\Models\Lead;
use App\Models\LeadCategory;
use App\Models\LeadOption;
use App\Models\User;
use App\Support\LeadScoreCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeadOptionTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Marketing',
            'last_name' => 'Admin',
            'email' => 'marketing'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeAdminWith(array $permissions): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Marketing',
            'last_name' => 'Admin',
            'email' => 'marketing'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin-api']);
            $admin->givePermissionTo($permission);
        }

        return $admin;
    }

    protected function makeLead(array $overrides = []): Lead
    {
        $customer = Customer::create([
            'legal_name' => 'Test Co',
            'industry' => 'it_tech',
        ]);

        $user = User::create([
            'first_name' => 'Test',
            'last_name' => 'User',
            'phone_number' => '09'.random_int(100000000, 999999999),
            'email' => 'u'.Str::random(5).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $customerUser = $customer->customerUsers()->create([
            'user_id' => $user->id,
            'organizational_unit' => 'marketing',
            'organizational_position' => 'manager',
            'is_default' => true,
        ]);

        return Lead::create(array_merge([
            'customer_id' => $customer->id,
            'customer_user_id' => $customerUser->id,
            'stage' => 'lead',
            'order_size' => 'large',
            'purchase_intent' => 'approved_budget_defined_time',
        ], $overrides));
    }

    public function test_index_and_types_return_seeded_options(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->getJson('/admin/lead-options?type=industry')
            ->assertOk()
            ->assertJsonCount(6, 'data')
            ->assertJsonPath('data.0.type', 'industry')
            ->assertJsonPath('data.0.key', 'banking_insurance_financial')
            ->assertJsonPath('data.0.score', 10);

        $industryKeys = collect($this->getJson('/admin/lead-options?type=industry')->json('data'))->pluck('key')->all();
        $this->assertNotContains('other', $industryKeys);

        $this->getJson('/admin/lead-options/types')
            ->assertOk()
            ->assertJsonFragment([
                'type' => 'industry',
                'scored' => true,
                'coefficient' => 2,
                'allows_other' => false,
            ])
            ->assertJsonFragment([
                'type' => 'lead_type',
                'scored' => false,
                'coefficient' => 0,
                'allows_other' => false,
            ]);
    }

    public function test_admin_can_create_update_and_delete_option(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $response = $this->postJson('/admin/lead-options', [
            'type' => 'order_size',
            'label' => 'Extra Large',
            'score' => 9,
        ])->assertCreated();

        $id = $response->json('data.lead_option.id');
        $key = $response->json('data.lead_option.key');

        $this->assertSame('extra_large', $key);

        $this->putJson("/admin/lead-options/{$id}", [
            'label' => 'بسیار بزرگ',
            'score' => 10,
            'is_active' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.lead_option.label', 'بسیار بزرگ')
            ->assertJsonPath('data.lead_option.score', 10)
            ->assertJsonPath('data.lead_option.is_active', false);

        $this->deleteJson("/admin/lead-options/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('lead_options', ['id' => $id]);
    }

    public function test_used_option_cannot_be_deleted(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->makeLead(['order_size' => 'large']);

        $option = LeadOption::where('type', 'order_size')->where('key', 'large')->firstOrFail();

        $this->deleteJson("/admin/lead-options/{$option->id}")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'resource_in_use')
            ->assertJsonPath('error.details.usage.leads', 1);
    }

    public function test_new_option_is_accepted_by_lead_validation(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead();

        $this->putJson("/admin/leads/{$lead->id}", [
            'order_size' => 'xlarge',
        ])->assertStatus(422)->assertJsonValidationErrors('order_size');

        $this->postJson('/admin/lead-options', [
            'type' => 'order_size',
            'key' => 'xlarge',
            'label' => 'XL',
            'score' => 10,
        ])->assertCreated();

        $this->putJson("/admin/leads/{$lead->id}", [
            'order_size' => 'xlarge',
        ])->assertOk()->assertJsonPath('data.order_size', 'xlarge');
    }

    public function test_scoring_uses_option_scores_and_marketing_settings(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead();

        $this->assertSame(92, (new LeadScoreCalculator)->score($lead));

        $this->putJson('/admin/settings/marketing', [
            'settings' => [
                'dropdowns' => [
                    'industry' => ['scored' => true, 'coefficient' => 5, 'allows_other' => true],
                ],
            ],
        ])->assertOk();

        $this->assertSame(5 * 6 + 10 + 20 + 30 + 20, (new LeadScoreCalculator)->score($lead));
    }

    public function test_lead_level_thresholds_come_from_settings(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->assertSame(LeadLevel::Diamond, LeadLevel::fromScore(90));

        $this->putJson('/admin/settings/marketing', [
            'settings' => [
                'lead_levels' => ['diamond' => 50, 'golden' => 40, 'silver' => 30],
            ],
        ])->assertOk();

        $this->assertSame(LeadLevel::Diamond, LeadLevel::fromScore(50));
        $this->assertSame(LeadLevel::Golden, LeadLevel::fromScore(40));
        $this->assertSame(LeadLevel::Silver, LeadLevel::fromScore(30));
        $this->assertSame(LeadLevel::Stone, LeadLevel::fromScore(29));
    }

    public function test_other_values_are_saved_and_validated(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead();

        // sady: industry no longer allows "other".
        $this->putJson("/admin/leads/{$lead->id}", [
            'other_values' => ['industry' => 'کشاورزی'],
        ])->assertStatus(422)->assertJsonValidationErrors('other_values');

        // A type configured to allow "other" accepts it.
        $this->putJson('/admin/settings/marketing', [
            'settings' => [
                'dropdowns' => [
                    'order_size' => [
                        'scored' => true,
                        'coefficient' => 3,
                        'allows_other' => true,
                        'other_score' => 5,
                    ],
                ],
            ],
        ])->assertOk();

        $this->putJson("/admin/leads/{$lead->id}", [
            'other_values' => ['order_size' => 'کشاورزی'],
        ])
            ->assertOk()
            ->assertJsonPath('data.other_values.order_size', 'کشاورزی');

        $this->assertSame(['order_size' => 'کشاورزی'], $lead->fresh()->other_values);

        $this->putJson("/admin/leads/{$lead->id}", [
            'other_values' => ['lead_type' => 'something'],
        ])->assertStatus(422)->assertJsonValidationErrors('other_values');
    }

    public function test_input_source_and_lead_category_accept_score(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/input-sources', [
            'name' => 'Scored Source',
            'score' => 7,
        ])->assertCreated()->assertJsonPath('data.score', 7);

        $this->postJson('/admin/lead-categories', [
            'name' => 'Scored Category',
            'score' => 4,
        ])->assertCreated()->assertJsonPath('data.lead_category.score', 4);

        $this->assertSame(7, InputSource::where('name', 'Scored Source')->firstOrFail()->score);
        $this->assertSame(4, LeadCategory::where('name', 'Scored Category')->firstOrFail()->score);
    }

    public function test_input_source_and_lead_category_can_be_scored(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $source = InputSource::create(['name' => 'Scored Source', 'is_active' => true, 'score' => 8]);
        $category = LeadCategory::create(['name' => 'Scored Cat', 'slug' => 'scored-cat', 'is_active' => true, 'score' => 5]);
        $lead = $this->makeLead([
            'input_source_id' => $source->id,
            'request_category_id' => $category->id,
        ]);

        $this->assertSame(92, (new LeadScoreCalculator)->score($lead));

        $this->putJson('/admin/settings/marketing', [
            'settings' => [
                'dropdowns' => [
                    'input_source' => ['scored' => true, 'coefficient' => 1, 'allows_other' => false],
                    'lead_category' => ['scored' => true, 'coefficient' => 2, 'allows_other' => false],
                ],
            ],
        ])->assertOk();

        $this->assertSame(92 + 8 + 10, (new LeadScoreCalculator)->score($lead));
    }

    public function test_lead_options_require_marketing_settings_permissions(): void
    {
        $viewer = $this->makeAdminWith(['marketing.settings.view']);
        $this->actingAs($viewer, 'admin-api');

        $this->getJson('/admin/lead-options')->assertOk();
        $this->getJson('/admin/lead-options/types')->assertOk();
        $this->postJson('/admin/lead-options', ['type' => 'order_size', 'label' => 'X'])->assertForbidden();

        $manager = $this->makeAdminWith(['marketing.settings.manage']);
        $this->actingAs($manager, 'admin-api');

        $this->postJson('/admin/lead-options', ['type' => 'order_size', 'label' => 'X'])->assertCreated();

        $none = $this->makeAdminWith([]);
        $this->actingAs($none, 'admin-api');

        $this->getJson('/admin/lead-options')->assertForbidden();
    }

    public function test_other_score_can_be_configured_for_scored_dropdown(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead();
        $lead->customer->update(['industry' => 'other']);
        $lead->refresh();

        $this->assertSame(80, (new LeadScoreCalculator)->score($lead));

        LeadOption::create([
            'type' => 'industry',
            'key' => 'other',
            'label' => 'سایر',
            'is_active' => true,
            'sort_order' => 7,
            'score' => 10,
        ]);

        $this->assertSame(80, (new LeadScoreCalculator)->score($lead));

        $this->putJson('/admin/settings/marketing', [
            'settings' => [
                'dropdowns' => [
                    'industry' => [
                        'scored' => true,
                        'coefficient' => 2,
                        'allows_other' => true,
                        'other_score' => 10,
                    ],
                ],
            ],
        ])->assertOk();

        $this->assertSame(100, (new LeadScoreCalculator)->score($lead));

        $lead->update(['other_values' => ['industry' => 'کشاورزی']]);

        $this->assertSame(100, (new LeadScoreCalculator)->score($lead));
    }

    public function test_scoring_reflects_current_option_scores(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead();

        $this->assertSame(92, (new LeadScoreCalculator)->score($lead));

        $option = LeadOption::where('type', 'order_size')->where('key', 'large')->firstOrFail();

        $this->putJson("/admin/lead-options/{$option->id}", ['score' => 5])->assertOk();

        $this->assertSame(92 - 30 + 15, (new LeadScoreCalculator)->score($lead));
    }

    public function test_other_is_rejected_for_industry(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead();

        $this->putJson("/admin/customers/{$lead->customer_id}", ['industry' => 'other'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('industry');

        $this->assertDatabaseMissing('lead_options', ['type' => 'industry', 'key' => 'other']);

        $this->postJson('/admin/lead-options', [
            'type' => 'industry',
            'key' => 'other',
            'label' => 'سایر',
        ])->assertStatus(422)->assertJsonValidationErrors('key');

        $this->postJson('/admin/lead-options', [
            'type' => 'order_size',
            'key' => 'other',
            'label' => 'سایر',
        ])->assertStatus(422)->assertJsonValidationErrors('key');
    }

    public function test_other_score_is_required_when_scored_and_allows_other(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->putJson('/admin/settings/marketing', [
            'settings' => [
                'dropdowns' => [
                    'order_size' => [
                        'scored' => true,
                        'coefficient' => 3,
                        'allows_other' => true,
                        'other_score' => null,
                    ],
                ],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('settings.dropdowns.order_size.other_score');

        $this->putJson('/admin/settings/marketing/dropdowns', [
            'value' => [
                'order_size' => [
                    'scored' => true,
                    'coefficient' => 3,
                    'allows_other' => true,
                    'other_score' => null,
                ],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('value.order_size.other_score');

        $this->putJson('/admin/settings/marketing', [
            'settings' => [
                'dropdowns' => [
                    'order_size' => [
                        'scored' => true,
                        'coefficient' => 3,
                        'allows_other' => true,
                        'other_score' => 5,
                    ],
                ],
            ],
        ])->assertOk();
    }

    public function test_phone_type_is_not_a_configurable_option(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $types = collect($this->getJson('/admin/lead-options/types')->assertOk()->json('data.types'))
            ->pluck('type')
            ->all();

        $this->assertNotContains('phone_type', $types);
        $this->assertDatabaseMissing('lead_options', ['type' => 'phone_type']);
    }
}
