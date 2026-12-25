<?php

namespace Database\Seeders;

use App\Models\LeadOption;
use App\Support\LeadOptionDefaults;
use Illuminate\Database\Seeder;

class LeadOptionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (LeadOptionDefaults::options() as $type => $options) {
            foreach ($options as $option) {
                LeadOption::firstOrCreate(
                    ['type' => $type, 'key' => $option['key']],
                    [
                        'label' => $option['label'],
                        'is_active' => true,
                        'sort_order' => $option['sort_order'],
                        'score' => $option['score'],
                    ],
                );
            }
        }
    }
}
