<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\State;
use Illuminate\Database\Seeder;

class CitySeeder extends Seeder
{
    public function run(): void
    {
        $csvPath = database_path('seeders/csv/cities.csv');
        $handle = fopen($csvPath, 'r');

        if ($handle === false) {
            return;
        }

        $states = State::pluck('id', 'name');

        while (($line = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $stateName = trim(ltrim($line[0] ?? '', "\xEF\xBB\xBF"));
            $cityName = trim($line[1] ?? '');

            if ($stateName === '' || $cityName === '') {
                continue;
            }

            $stateId = $states[$stateName] ?? null;

            if ($stateId === null) {
                continue;
            }

            City::firstOrCreate(['state_id' => $stateId, 'name' => $cityName]);
        }

        fclose($handle);
    }
}
