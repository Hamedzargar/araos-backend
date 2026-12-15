<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use App\Support\AppSettings;
use Illuminate\Database\Seeder;

class AppSettingSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('settings', []) as $group => $definition) {
            foreach ($definition['settings'] ?? [] as $key => $setting) {
                AppSetting::firstOrCreate(
                    ['group' => $group, 'key' => $key],
                    ['value' => $setting['default'], 'type' => $setting['type']],
                );
            }
        }

        app(AppSettings::class)->flush();
    }
}
