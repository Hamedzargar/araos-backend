<?php

namespace Database\Seeders;

use App\Models\BundleCategory;
use Illuminate\Database\Seeder;

class BundleCategorySeeder extends Seeder
{
    public function run(): void
    {
        $tree = [
            'gift-packages' => [
                'name' => 'پکیج‌های هدیه',
                'children' => [
                    'occasion-gifts' => 'هدایای مناسبتی',
                    'corporate-gifts' => 'هدایای سازمانی',
                ],
            ],
            'welcome-packages' => [
                'name' => 'پکیج‌های خوش‌آمدگویی',
                'children' => [],
            ],
            'custom-packages' => [
                'name' => 'پکیج‌های سفارشی',
                'children' => [],
            ],
        ];

        foreach ($tree as $slug => $data) {
            $parent = BundleCategory::firstOrCreate(
                ['slug' => $slug],
                ['name' => $data['name'], 'parent_id' => null]
            );

            foreach ($data['children'] as $childSlug => $childName) {
                BundleCategory::firstOrCreate(
                    ['slug' => $childSlug],
                    ['name' => $childName, 'parent_id' => $parent->id]
                );
            }
        }
    }
}
