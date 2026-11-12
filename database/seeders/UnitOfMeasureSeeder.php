<?php

namespace Database\Seeders;

use App\Models\UnitOfMeasure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UnitOfMeasureSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            1 => ['name' => 'تعداد', 'symbol' => 'عدد'],
            2 => ['name' => 'کیلوگرم', 'symbol' => 'کیلوگرم'],
            3 => ['name' => 'گرم', 'symbol' => 'گرم'],
            4 => ['name' => 'لیتر', 'symbol' => 'لیتر'],
            5 => ['name' => 'متر', 'symbol' => 'متر'],
            6 => ['name' => 'بسته', 'symbol' => 'بسته'],
            7 => ['name' => 'جعبه', 'symbol' => 'جعبه'],
            8 => ['name' => 'دست', 'symbol' => 'دست'],
            9 => ['name' => 'قطعه', 'symbol' => 'قطعه'],
        ];

        foreach ($units as $id => $unit) {
            UnitOfMeasure::updateOrCreate(['id' => $id], $unit);
        }

        DB::statement("SELECT setval('unit_of_measures_id_seq', (SELECT COALESCE(MAX(id), 1) FROM unit_of_measures))");
    }
}
