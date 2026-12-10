<?php

namespace Database\Seeders;

use App\Models\LeadCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class LeadCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'جذب مشتری',
            'تعامل برند',
            'حفظ و وفادارسازی',
            'روابط استراتژیک',
            'فعال‌سازی رویداد',
        ];

        foreach ($categories as $name) {
            LeadCategory::updateOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'is_active' => true],
            );
        }
    }
}
