<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

class PermissionSeeder extends Seeder
{
    /**
     * Fixed department list (grouping + filtering only).
     */
    protected const DEPARTMENTS = [
        'product' => 'محصولات',
        'supply' => 'تأمین',
        'warehouse' => 'انبار',
        'design' => 'طراحی',
        'production' => 'تولید',
        'operation' => 'عملیات',
        'marketing' => 'بازاریابی',
        'sale' => 'فروش',
        'finance' => 'مالی',
        'crm' => 'CRM',
        'hr' => 'منابع انسانی',
        'management' => 'مدیریت',
    ];

    public function run(): void
    {
        $this->createPermissions();
        $this->createDepartments();
        $this->createRoles();
    }

    protected function createDepartments(): void
    {
        foreach (self::DEPARTMENTS as $slug => $name) {
            Department::firstOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'is_active' => true],
            );
        }

        $this->command?->info('Departments created.');
    }

    protected function createPermissions(): void
    {
        foreach (config('permissions', []) as $group) {
            foreach (array_keys($group['permissions'] ?? []) as $permission) {
                Permission::firstOrCreate([
                    'name' => $permission,
                    'guard_name' => 'admin-api',
                ]);
            }
        }
        $this->command?->info('Standardized permissions created.');
    }

    protected function createRoles(): void
    {
        $role = Role::firstOrCreate([
            'name' => 'super-admin',
            'guard_name' => 'admin-api',
            'team_id' => null,
        ]);

        $role->update([
            'label' => 'مدیر ارشد',
            'description' => 'دسترسی کامل به همه بخش‌ها',
            'modules' => array_keys(config('permissions', [])),
        ]);

        $role->givePermissionTo(Permission::where('guard_name', 'admin-api')->get());

        $this->command?->info('Super-admin role created.');
    }
}
