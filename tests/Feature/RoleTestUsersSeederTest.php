<?php

namespace Tests\Feature;

use App\Models\Admin;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\RoleTestUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RoleTestUsersSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_one_active_admin_per_role(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RoleTestUsersSeeder::class);

        $this->assertSame(26, Admin::where('email', 'like', '%@ara.com')->count());
        $this->assertSame(
            26,
            Admin::where('email', 'like', '%@ara.com')->whereHas('globalRoles')->count(),
        );

        $crmManager = Admin::where('email', 'crm-manager@ara.com')->firstOrFail();
        $this->assertTrue($crmManager->is_active);
        $this->assertTrue(Hash::check('12345678', $crmManager->password));
        $this->assertTrue($crmManager->hasRole('crm-manager'));

        $systemManager = Admin::where('email', 'system-manager@ara.com')->firstOrFail();
        $this->assertTrue($systemManager->hasRole('system-manager'));
    }
}
