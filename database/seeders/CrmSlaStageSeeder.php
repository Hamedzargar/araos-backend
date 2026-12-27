<?php

namespace Database\Seeders;

use App\Enums\LeadStage;
use App\Models\CrmSlaStage;
use Illuminate\Database\Seeder;

class CrmSlaStageSeeder extends Seeder
{
    public function run(): void
    {
        foreach (LeadStage::cases() as $stage) {
            // sady: مراحل بدون چرخه زمانی/SLA seed نمی‌شوند
            if (in_array($stage->value, CrmSlaStage::EXCLUDED_KEYS, true)) {
                continue;
            }

            CrmSlaStage::firstOrCreate(
                ['key' => $stage->value],
                [
                    'name' => $stage->label(),
                    'deadline_hours' => 24,
                    'warning_percent' => 75,
                ]
            );
        }
    }
}
