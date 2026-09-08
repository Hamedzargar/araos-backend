<?php

namespace Database\Seeders;

use App\Models\Brand;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class BrandSeeder extends Seeder
{
    public function run(): void
    {
        $brands = [
            ['name' => 'آرا', 'parent' => null],
            ['name' => 'آراکو', 'parent' => 'آرا'],
            ['name' => 'پارسیان', 'parent' => null],
            ['name' => 'نوین', 'parent' => null],
        ];

        foreach ($brands as $brand) {
            $parentId = null;
            if ($brand['parent']) {
                $parent = Brand::where('slug', Str::slug($brand['parent']))->first();
                $parentId = $parent?->id;
            }

            Brand::firstOrCreate(
                ['slug' => Str::slug($brand['name'])],
                ['name' => $brand['name'], 'parent_id' => $parentId]
            );
        }
    }
}
