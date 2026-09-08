<?php

namespace Database\Seeders;

use App\Models\UnitOfMeasure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UnitOfMeasureSeeder extends Seeder
{
    public function run(): void
    {
        // ID 1 is a system constant: "Count" / "تعداد"
        if (! UnitOfMeasure::whereKey(1)->exists()) {
            DB::table('unit_of_measures')->insert([
                'id' => 1,
                'name' => 'Count',
                'symbol' => 'تعداد',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Explicit id insert does not advance the sequence; realign it.
        DB::statement("SELECT setval('unit_of_measures_id_seq', (SELECT COALESCE(MAX(id), 1) FROM unit_of_measures))");

        UnitOfMeasure::firstOrCreate(['name' => 'Piece'], ['symbol' => 'قطعه']);
        UnitOfMeasure::firstOrCreate(['name' => 'Set'], ['symbol' => 'دست']);
        UnitOfMeasure::firstOrCreate(['name' => 'Box'], ['symbol' => 'جعبه']);
        UnitOfMeasure::firstOrCreate(['name' => 'Kilogram'], ['symbol' => 'کیلوگرم']);
    }
}
