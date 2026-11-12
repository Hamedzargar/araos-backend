<?php

namespace Database\Seeders;

use App\Models\Color;
use Illuminate\Database\Seeder;

class ColorSeeder extends Seeder
{
    public function run(): void
    {
        $colors = [
            ['name' => 'سفید', 'hex' => '#FFFFFF'],
            ['name' => 'مشکی', 'hex' => '#000000'],
            ['name' => 'خاکستری', 'hex' => '#808080'],
            ['name' => 'قرمز', 'hex' => '#FF0000'],
            ['name' => 'آبی', 'hex' => '#0000FF'],
            ['name' => 'سبز', 'hex' => '#00A651'],
            ['name' => 'زرد', 'hex' => '#FFD400'],
            ['name' => 'نارنجی', 'hex' => '#FF7A00'],
            ['name' => 'بنفش', 'hex' => '#7A00FF'],
            ['name' => 'صورتی', 'hex' => '#FF69B4'],
            ['name' => 'چند رنگ', 'hex' => '#FFFFFF'],
        ];

        foreach ($colors as $color) {
            Color::firstOrCreate(
                ['name' => $color['name']],
                ['hex' => $color['hex'], 'is_active' => true]
            );
        }
    }
}
