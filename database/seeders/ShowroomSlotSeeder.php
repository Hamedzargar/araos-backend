<?php

namespace Database\Seeders;

use App\Support\ShowroomScheduleGenerator;
use Illuminate\Database\Seeder;

class ShowroomSlotSeeder extends Seeder
{
    public function run(): void
    {
        (new ShowroomScheduleGenerator)->generate();
    }
}
