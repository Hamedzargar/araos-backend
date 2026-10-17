<?php

namespace Database\Seeders;

use App\Models\CrmDataRule;
use Illuminate\Database\Seeder;

class CrmDataRuleSeeder extends Seeder
{
    public function run(): void
    {
        $rules = [
            ['key' => 'legal_name', 'name' => 'یکتایی نام حقوقی'],
            ['key' => 'national_id', 'name' => 'یکتایی شناسه ملی'],
            ['key' => 'trade_name', 'name' => 'یکتایی نام تجاری'],
            ['key' => 'phone', 'name' => 'یکتایی شماره تماس'],
        ];

        foreach ($rules as $rule) {
            CrmDataRule::firstOrCreate(
                ['key' => $rule['key']],
                ['name' => $rule['name'], 'is_active' => true]
            );
        }
    }
}
