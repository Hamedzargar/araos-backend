<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Create or find the super-admin role with the correct guard
        $superAdminRole = Role::firstOrCreate([
            'name' => 'super-admin',
            'guard_name' => 'admin-api',
        ]);

        // 2. Create or find the initial admin record
        $admin = Admin::firstOrCreate(
            ['email' => env('ADMIN_SEED_EMAIL', 'superadmin@ara.com')],
            [
                'first_name' => 'مدیر',
                'last_name' => 'سیستم',
                'password' => Hash::make(env('ADMIN_SEED_PASSWORD', '852456')),
            ]
        );

        // 3. Assign the super-admin role
        $admin->assignRole($superAdminRole);

        // 4. Tester admin (development only; disable with ADMIN_SEED_TESTER=false)
        if (env('ADMIN_SEED_TESTER', true)) {
            $tester = Admin::firstOrCreate(
                ['email' => 'tester@ara.com'],
                [
                    'first_name' => 'تستر',
                    'last_name' => 'سیستم',
                    'password' => Hash::make('123456@Ara'),
                ]
            );

            $tester->assignRole($superAdminRole);
        }
    }
}
