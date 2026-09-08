<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        // Root categories
        $categories = [
            ['name' => 'چاپ', 'slug' => 'printing'],
            ['name' => 'برندینگ', 'slug' => 'branding'],
        ];

        foreach ($categories as $category) {
            Category::firstOrCreate(
                ['slug' => $category['slug']],
                ['name' => $category['name'], 'parent_id' => null]
            );
        }

        // Add one child category for hierarchy demo
        $parent = Category::where('slug', 'printing')->first();
        if ($parent) {
            Category::firstOrCreate(
                ['slug' => 'digital-printing'],
                ['name' => 'چاپ دیجیتال', 'parent_id' => $parent->id]
            );
        }
    }
}
