<?php

namespace Database\Seeders;

use App\Models\BundleCategory;
use Illuminate\Database\Seeder;

class BundleCategorySeeder extends Seeder
{
    public function run(): void
    {
        // Root categories
        $categories = [
            ['name' => 'پکیج‌های تبلیغاتی', 'slug' => 'promotional-packages'],
            ['name' => 'پکیج‌های بسته‌بندی', 'slug' => 'packaging-packages'],
        ];

        foreach ($categories as $category) {
            BundleCategory::firstOrCreate(
                ['slug' => $category['slug']],
                ['name' => $category['name'], 'parent_id' => null]
            );
        }

        // Add one child for hierarchy demo
        $parent = BundleCategory::where('slug', 'promotional-packages')->first();
        if ($parent) {
            BundleCategory::firstOrCreate(
                ['slug' => 'corporate-gift-packages'],
                ['name' => 'پکیج‌های هدایای سازمانی', 'parent_id' => $parent->id]
            );
        }
    }
}