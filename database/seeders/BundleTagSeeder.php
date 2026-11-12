<?php

namespace Database\Seeders;

use App\Models\BundleTag;
use Illuminate\Database\Seeder;

class BundleTagSeeder extends Seeder
{
    public function run(): void
    {
        $tags = [
            'welcome' => 'خوش آمدگویی',
            'yalda-gift' => 'هدیه یلدا',
            'nowruz-gift' => 'هدیه نوروز',
            'birthday-gift' => 'هدیه تولد',
            'wedding-gift' => 'هدیه عروسی',
            'corporate-gift' => 'هدیه سازمانی',
            'best-seller' => 'پرفروش',
            'special' => 'ویژه',
            'new' => 'جدید',
        ];

        foreach ($tags as $slug => $name) {
            BundleTag::firstOrCreate(
                ['slug' => $slug],
                ['name' => $name]
            );
        }
    }
}
