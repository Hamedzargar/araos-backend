<?php

namespace Database\Seeders;

use App\Models\SupplierCategory;
use App\Support\Slug;
use Illuminate\Database\Seeder;

class SupplierCategorySeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->categories() as $name => $slug) {
            SupplierCategory::firstOrCreate(
                ['name' => $name],
                [
                    'slug' => Slug::unique($slug, 'supplier_categories'),
                    'is_active' => true,
                ],
            );
        }
    }

    /**
     * @return array<string, string>
     */
    protected function categories(): array
    {
        return [
            'داخلی' => 'internal',
            'بازرگانی' => 'commercial',
        ];
    }
}
