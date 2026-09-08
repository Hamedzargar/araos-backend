<?php

namespace Database\Seeders;

use App\Models\Operation;
use App\Models\OperationGroup;
use Illuminate\Database\Seeder;

class OperationSeeder extends Seeder
{
    public function run(): void
    {
        $groups = [
            ['name' => 'چاپ', 'slug' => 'printing', 'operations' => [
                ['name' => 'چاپ تک‌رنگ', 'price' => 5000],
                ['name' => 'چاپ دورنگ', 'price' => 9000],
                ['name' => 'چاپ فول‌رنگ', 'price' => 15000],
            ]],
            ['name' => 'برش', 'slug' => 'finishing', 'operations' => [
                ['name' => 'برش موضعی', 'price' => 3000],
                ['name' => 'برش تمام‌رو', 'price' => 4500],
            ]],
            ['name' => 'برش‌کاری', 'slug' => 'cutting', 'operations' => [
                ['name' => 'برش لیزر', 'price' => 7000],
                ['name' => 'برش قالب', 'price' => 8000],
            ]],
        ];

        foreach ($groups as $groupData) {
            $group = OperationGroup::firstOrCreate(
                ['slug' => $groupData['slug']],
                ['name' => $groupData['name']]
            );

            foreach ($groupData['operations'] as $operationData) {
                Operation::firstOrCreate(
                    ['name' => $operationData['name'], 'operation_group_id' => $group->getKey()],
                    [
                        'price' => $operationData['price'],
                        'last_price_updated_at' => now(),
                    ]
                );
            }
        }
    }
}
