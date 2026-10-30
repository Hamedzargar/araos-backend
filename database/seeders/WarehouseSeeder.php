<?php

namespace Database\Seeders;

use App\Models\Warehouse;
use Illuminate\Database\Seeder;

class WarehouseSeeder extends Seeder
{
    public function run(): void
    {
        Warehouse::firstOrCreate(
            ['is_main' => true],
            ['name' => 'انبار مرکزی', 'is_active' => true],
        );
    }
}
