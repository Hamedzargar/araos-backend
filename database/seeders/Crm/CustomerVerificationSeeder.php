<?php

namespace Database\Seeders\Crm;

use App\Actions\Crm\SaveCustomerAction;
use App\Models\City;
use App\Models\Customer;
use App\Models\State;
use Illuminate\Database\Seeder;

class CustomerVerificationSeeder extends Seeder
{
    public function run(): void
    {
        $states = State::orderBy('id')->get();

        foreach (CrmDemoData::leads() as $index => $definition) {
            $customer = Customer::whereRaw(
                'LOWER(trade_name) = ?',
                [mb_strtolower($definition['trade_name'])]
            )->first();

            if (! $customer) {
                continue;
            }

            $state = $states[$index % max(1, $states->count())] ?? null;
            $city = $state ? City::where('state_id', $state->getKey())->orderBy('id')->first() : null;
            $existingAddress = $customer->addresses()->where('is_default', true)->first();

            (new SaveCustomerAction)->execute([
                'legal_name' => $definition['organization_name'],
                'trade_name' => $definition['trade_name'],
                'industry' => $definition['industry'],
                'organization_size' => $definition['organization_size'],
                'email' => 'info'.($index + 1).'@demo.test',
                'national_id' => '10'.str_pad((string) ($index + 1), 9, '0', STR_PAD_LEFT),
                'economic_code' => '20'.str_pad((string) ($index + 1), 10, '0', STR_PAD_LEFT),
                'number_of_employees' => 50 + ($index * 25),
                'is_active' => true,
                'addresses' => [[
                    'id' => $existingAddress?->getKey(),
                    'address_name' => 'دفتر مرکزی',
                    'state_id' => $state?->getKey(),
                    'city_id' => $city?->getKey(),
                    'address_detail' => 'تهران، خیابان نمونه، پلاک '.($index + 1),
                    'postal_code' => '1234567890',
                    'phone_number' => $definition['phone'],
                    'is_default' => true,
                ]],
                'relations' => [[
                    'phone' => $definition['phone'],
                    'full_name' => $definition['full_name'],
                    'email' => $definition['email'],
                    'organizational_unit' => $definition['organizational_unit'],
                    'organizational_position' => $definition['organizational_position'],
                    'is_default' => true,
                ]],
            ], $customer);
        }
    }
}
