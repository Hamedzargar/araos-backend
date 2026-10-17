<?php

namespace Database\Seeders;

use App\Models\State;
use Illuminate\Database\Seeder;

class StateSeeder extends Seeder
{
    public function run(): void
    {
        $csvPath = database_path('seeders/csv/cities.csv');
        $handle = fopen($csvPath, 'r');

        if ($handle === false) {
            return;
        }

        $seen = [];

        while (($line = fgetcsv($handle, null, ',', '"', '')) !== false) {
            // The first cell carries a UTF-8 BOM on the first row.
            $stateName = trim(ltrim($line[0] ?? '', "\xEF\xBB\xBF"));

            if ($stateName !== '' && ! isset($seen[$stateName])) {
                $seen[$stateName] = true;
                State::firstOrCreate(['name' => $stateName]);
            }
        }

        fclose($handle);
    }
}
