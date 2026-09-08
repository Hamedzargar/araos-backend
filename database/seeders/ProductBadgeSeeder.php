<?php

namespace Database\Seeders;

use App\Models\ProductBadge;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ProductBadgeSeeder extends Seeder
{
    public function run(): void
    {
        $badges = ['پرفروش', 'جدید', 'تأمین‌کننده معتبر'];

        foreach ($badges as $name) {
            ProductBadge::firstOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name]
            );
        }
    }
}
