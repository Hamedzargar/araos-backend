<?php

namespace Database\Seeders;

use App\Models\BundleBadge;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class BundleBadgeSeeder extends Seeder
{
    public function run(): void
    {
        $badges = ['پرفروش', 'جدید', 'تأمین‌کننده معتبر'];

        foreach ($badges as $name) {
            BundleBadge::firstOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name]
            );
        }
    }
}
