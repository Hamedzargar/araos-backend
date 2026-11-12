<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $tree = [
            'bottles' => [
                'name' => 'بطری‌ها',
                'children' => [
                    'glass-bottles' => 'بطری‌های شیشه‌ای',
                    'plastic-bottles' => 'بطری‌های پلاستیکی',
                ],
            ],
            'nuts-and-kernels' => [
                'name' => 'آجیل و مغز',
                'children' => [
                    'nuts' => 'آجیل',
                    'kernels' => 'مغزها',
                ],
            ],
            'handicrafts' => [
                'name' => 'صنایع دستی',
                'children' => [
                    'pottery-and-ceramics' => 'سفال و سرامیک',
                    'handwoven-textiles' => 'منسوجات دستباف',
                ],
            ],
            'packaging' => [
                'name' => 'بسته‌بندی',
                'children' => [
                    'boxes-and-cartons' => 'جعبه و کارتن',
                    'bags-and-sacks' => 'ساک و کیسه',
                ],
            ],
            'promotional-gifts' => [
                'name' => 'هدایای تبلیغاتی',
                'children' => [
                    'stationery' => 'لوازم تحریر',
                    'accessories' => 'اکسسوری',
                ],
            ],
        ];

        foreach ($tree as $slug => $data) {
            $parent = Category::firstOrCreate(
                ['slug' => $slug],
                ['name' => $data['name'], 'parent_id' => null]
            );

            foreach ($data['children'] as $childSlug => $childName) {
                Category::firstOrCreate(
                    ['slug' => $childSlug],
                    ['name' => $childName, 'parent_id' => $parent->id]
                );
            }
        }
    }
}
