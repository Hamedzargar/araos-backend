<?php

namespace Database\Seeders;

use App\Enums\ExtraFeeType;
use App\Enums\FeeVisibility;
use App\Models\ExtraFee;
use Illuminate\Database\Seeder;

class ExtraFeeSeeder extends Seeder
{
    public function run(): void
    {
        $fees = [
            ['name' => 'هزینه بسته‌بندی', 'type' => ExtraFeeType::Flat->value, 'value' => 10000, 'visibility' => FeeVisibility::Public->value],
            ['name' => 'هزینه ارسال', 'type' => ExtraFeeType::Flat->value, 'value' => 25000, 'visibility' => FeeVisibility::Public->value],
            ['name' => 'هزینه طراحی', 'type' => ExtraFeeType::Percentage->value, 'value' => 5, 'visibility' => FeeVisibility::Private->value],
        ];

        foreach ($fees as $fee) {
            ExtraFee::firstOrCreate(
                ['name' => $fee['name']],
                $fee
            );
        }
    }
}
