<?php

namespace Database\Seeders;

use App\Models\BundleBadge;
use Illuminate\Database\Seeder;

class BundleBadgeSeeder extends Seeder
{
    public function run(): void
    {
        $badges = [
            ['slug' => 'best-seller', 'name' => 'پرفروش', 'color' => '#FF7A00', 'icon' => 'fire'],
            ['slug' => 'new', 'name' => 'جدید', 'color' => '#00A651', 'icon' => 'sparkles'],
            ['slug' => 'special', 'name' => 'ویژه', 'color' => '#7A00FF', 'icon' => 'star'],
            ['slug' => 'trusted-supplier', 'name' => 'تأمین‌کننده معتبر', 'color' => '#0000FF', 'icon' => 'shield-check'],
            ['slug' => 'special-offer', 'name' => 'پیشنهاد ویژه', 'color' => '#FF0000', 'icon' => 'tag'],
        ];

        foreach ($badges as $badge) {
            BundleBadge::firstOrCreate(
                ['slug' => $badge['slug']],
                [
                    'name' => $badge['name'],
                    'color' => $badge['color'],
                    'icon' => $badge['icon'],
                ]
            );
        }
    }
}
