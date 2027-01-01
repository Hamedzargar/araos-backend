<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AppSetting;
use App\Support\AppSettings;
use App\Support\SaleMethods;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AppSettingTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Actor',
            'last_name' => 'Admin',
            'email' => 'settings-actor@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    public function test_crm_settings_group_no_longer_exposes_legacy_sla_entry(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $keys = collect($this->getJson('/admin/settings/crm')->assertOk()->json('data.settings'))
            ->pluck('key')
            ->all();

        $this->assertNotContains('sla', $keys);
        $this->assertContains('happy_call_delay_days', $keys);
    }

    public function test_index_returns_setting_groups(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->getJson('/admin/settings')
            ->assertOk()
            ->assertJsonPath('data.groups.0.key', 'pricing')
            ->assertJsonStructure([
                'data' => [
                    'groups' => [
                        ['key', 'label', 'settings' => [['key', 'label', 'type', 'value', 'default']]],
                    ],
                ],
            ]);
    }

    public function test_update_group_persists_and_overlays_config(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->putJson('/admin/settings/pricing', [
            'settings' => ['dollar_to_rial' => 2900000],
        ])->assertOk();

        $this->assertDatabaseHas('app_settings', [
            'group' => 'pricing',
            'key' => 'dollar_to_rial',
        ]);
        $this->assertSame(2900000, config('pricing.dollar_to_rial'));
    }

    public function test_update_single_key(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->putJson('/admin/settings/showroom/slot_minutes', [
            'value' => 45,
        ])->assertOk()->assertJsonPath('data.value', 45);

        $this->assertSame(45, config('showroom.slot_minutes'));
    }

    public function test_reset_restores_defaults(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        app(AppSettings::class)->set('pricing.dollar_to_rial', 3000000);

        $this->postJson('/admin/settings/pricing/reset')->assertOk();

        $this->assertSame(2800000, config('pricing.dollar_to_rial'));
        $this->assertDatabaseHas('app_settings', [
            'group' => 'pricing',
            'key' => 'dollar_to_rial',
        ]);
    }

    public function test_invalid_value_is_rejected(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->putJson('/admin/settings/pricing', [
            'settings' => ['dollar_to_rial' => 0],
        ])->assertStatus(422)->assertJsonValidationErrors('settings.dollar_to_rial');
    }

    public function test_unknown_group_returns_404(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->getJson('/admin/settings/unknown')->assertNotFound();
    }

    public function test_settings_are_audited(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->putJson('/admin/settings/pricing', [
            'settings' => ['dollar_to_rial' => 2900000],
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'subject_type' => AppSetting::class,
        ]);
    }

    public function test_sale_method_rates_support_custom_methods(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $methods = [
            ['key' => 'online', 'label' => 'اینترنتی', 'rate' => 0.04],
            ['key' => 'broker', 'label' => 'واسطه', 'rate' => 0.08],
            ['key' => 'internal', 'label' => 'داخلی', 'rate' => 0.10],
            ['key' => 'partner', 'label' => 'همکار', 'rate' => 0.12],
        ];

        $this->putJson('/admin/settings/pricing', [
            'settings' => ['sale_method_rates' => $methods],
        ])->assertOk()
            ->assertJsonPath('data.settings.7.value.3.key', 'partner')
            ->assertJsonPath('data.settings.7.value.3.label', 'همکار')
            ->assertJsonPath('data.settings.7.value.3.rate', 0.12);

        $this->assertSame('همکار', SaleMethods::label('partner'));
        $this->assertSame(0.12, SaleMethods::rate('partner'));
    }

    public function test_sale_method_rates_reject_duplicate_keys_and_empty_list(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->putJson('/admin/settings/pricing', [
            'settings' => [
                'sale_method_rates' => [
                    ['key' => 'online', 'label' => 'الف', 'rate' => 0.04],
                    ['key' => 'online', 'label' => 'ب', 'rate' => 0.05],
                ],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('settings.sale_method_rates.1.key');

        $this->putJson('/admin/settings/pricing', [
            'settings' => ['sale_method_rates' => []],
        ])->assertStatus(422)->assertJsonValidationErrors('settings.sale_method_rates');
    }
}
