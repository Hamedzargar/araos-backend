<?php

namespace Database\Seeders;

use App\Models\BundleTag;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class BundleTagSeeder extends Seeder
{
    public function run(): void
    {
        $tags = ['پرفروش', 'ویژه', 'جدید', 'فصلی'];

        foreach ($tags as $name) {
            BundleTag::firstOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name]
            );
        }
    }
}
