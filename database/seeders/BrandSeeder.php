<?php

namespace Database\Seeders;

use App\Models\Brand;
use Illuminate\Database\Seeder;

class BrandSeeder extends Seeder
{
    public function run(): void
    {
        $brands = [
            ['slug' => 'ara', 'name' => 'آرا', 'parent' => null],
            ['slug' => 'arako', 'name' => 'آراکو', 'parent' => 'ara'],
            ['slug' => 'parsian', 'name' => 'پارسیان', 'parent' => null],
            ['slug' => 'novin', 'name' => 'نوین', 'parent' => null],
        ];

        foreach ($brands as $brand) {
            $parentId = $brand['parent']
                ? Brand::where('slug', $brand['parent'])->value('id')
                : null;

            Brand::firstOrCreate(
                ['slug' => $brand['slug']],
                ['name' => $brand['name'], 'parent_id' => $parentId]
            );
        }
    }
}
