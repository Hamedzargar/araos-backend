<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class RoleTestUsersSeeder extends Seeder
{
    /**
     * One active test admin per seeded role (password: 12345678).
     */
    protected const USERS = [
        ['email' => 'crm-manager@ara.com', 'last_name' => 'CRM مدیر', 'role' => 'crm-manager'],
        ['email' => 'crm-specialist@ara.com', 'last_name' => 'CRM کارشناس', 'role' => 'crm-specialist'],
        ['email' => 'data-entry-specialist@ara.com', 'last_name' => 'کارشناس ورود اطلاعات', 'role' => 'data-entry-specialist'],
        ['email' => 'delivery-specialist@ara.com', 'last_name' => 'کارشناس تحویل', 'role' => 'delivery-specialist'],
        ['email' => 'design-operations-specialist@ara.com', 'last_name' => 'کارشناس عملیات طراحی', 'role' => 'design-operations-specialist'],
        ['email' => 'finance-manager@ara.com', 'last_name' => 'مدیر مالی', 'role' => 'finance-manager'],
        ['email' => 'finance-specialist@ara.com', 'last_name' => 'کارشناس مالی', 'role' => 'finance-specialist'],
        ['email' => 'lead-evaluator@ara.com', 'last_name' => 'ارزیاب لید', 'role' => 'lead-evaluator'],
        ['email' => 'marketing-manager@ara.com', 'last_name' => 'مدیر مارکتینگ', 'role' => 'marketing-manager'],
        ['email' => 'marketing-specialist@ara.com', 'last_name' => 'کارشناس مارکتینگ', 'role' => 'marketing-specialist'],
        ['email' => 'marketing-team-lead@ara.com', 'last_name' => 'سرپرست تیم مارکتینگ', 'role' => 'marketing-team-lead'],
        ['email' => 'operations-manager@ara.com', 'last_name' => 'مدیر عملیات', 'role' => 'operations-manager'],
        ['email' => 'print-specialist@ara.com', 'last_name' => 'کارشناس چاپ', 'role' => 'print-specialist'],
        ['email' => 'production-manager@ara.com', 'last_name' => 'مدیر تولید', 'role' => 'production-manager'],
        ['email' => 'production-specialist@ara.com', 'last_name' => 'کارشناس تولید', 'role' => 'production-specialist'],
        ['email' => 'product-manager@ara.com', 'last_name' => 'مدیر محصول', 'role' => 'product-manager'],
        ['email' => 'product-specialist@ara.com', 'last_name' => 'کارشناس محصول', 'role' => 'product-specialist'],
        ['email' => 'qc-specialist@ara.com', 'last_name' => 'QC کارشناس', 'role' => 'qc-specialist'],
        ['email' => 'sales-manager@ara.com', 'last_name' => 'مدیر فروش', 'role' => 'sales-manager'],
        ['email' => 'sales-specialist@ara.com', 'last_name' => 'کارشناس فروش', 'role' => 'sales-specialist'],
        ['email' => 'supply-manager@ara.com', 'last_name' => 'مدیر تامین', 'role' => 'supply-manager'],
        ['email' => 'supply-specialist@ara.com', 'last_name' => 'کارشناس تامین', 'role' => 'supply-specialist'],
        ['email' => 'system-manager@ara.com', 'last_name' => 'مدیر سیستم', 'role' => 'system-manager'],
        ['email' => 'treasury-specialist@ara.com', 'last_name' => 'کارشناس خزانه', 'role' => 'treasury-specialist'],
        ['email' => 'warehouse-manager@ara.com', 'last_name' => 'مدیر انبار', 'role' => 'warehouse-manager'],
        ['email' => 'warehouse-specialist@ara.com', 'last_name' => 'کارشناس انبار', 'role' => 'warehouse-specialist'],
    ];

    public function run(): void
    {
        if (! env('ADMIN_SEED_ROLE_TESTERS', true)) {
            return;
        }

        foreach (self::USERS as $user) {
            $admin = Admin::firstOrCreate(
                ['email' => $user['email']],
                [
                    'first_name' => 'تست',
                    'last_name' => $user['last_name'],
                    'password' => Hash::make('12345678'),
                    'is_active' => true,
                ],
            );

            $role = Role::where('name', $user['role'])
                ->where('guard_name', 'admin-api')
                ->whereNull('team_id')
                ->first();

            if ($role) {
                $admin->assignRole($role);
            }
        }

        $this->command?->info('Role test users seeded.');
    }
}
