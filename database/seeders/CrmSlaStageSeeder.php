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
