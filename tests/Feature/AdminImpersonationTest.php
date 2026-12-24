<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminImpersonationTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(string $email, string $roleName): Admin
    {
        $role = Role::firstOrCreate([
            'name' => $roleName,
            'guard_name' => 'admin-api',
            'team_id' => null,
        ]);

        $admin = Admin::create([
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => $email,
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    public function test_switch_routes_return_404_when_disabled(): void
    {
        config(['app.impersonation_enabled' => false]);

        $this->getJson('/admin/auth/switchable-users')->assertNotFound();
        $this->postJson('/admin/auth/switch', ['email' => 'x@example.com'])->assertNotFound();
    }

    public function test_switchable_users_lists_admins_when_enabled(): void
    {
        config(['app.impersonation_enabled' => true]);

        $this->makeAdmin('crm-manager@ara.com', 'crm-manager');

        $this->getJson('/admin/auth/switchable-users')
            ->assertOk()
            ->assertJsonFragment(['email' => 'crm-manager@ara.com']);
    }

    public function test_switch_issues_a_working_token_for_the_target_admin(): void
    {
        config(['app.impersonation_enabled' => true]);

        $this->makeAdmin('sales-manager@ara.com', 'sales-manager');

        $response = $this->postJson('/admin/auth/switch', ['email' => 'sales-manager@ara.com'])
            ->assertOk()
            ->assertJsonPath('admin.email', 'sales-manager@ara.com')
            ->assertJsonStructure(['access_token', 'token_type', 'admin']);

        $token = $response->json('access_token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/admin/auth/me')
            ->assertOk()
            ->assertJsonPath('admin.email', 'sales-manager@ara.com');
    }

    public function test_switch_by_admin_id_and_validates_target(): void
    {
        config(['app.impersonation_enabled' => true]);

        $target = $this->makeAdmin('warehouse-manager@ara.com', 'warehouse-manager');

        $this->postJson('/admin/auth/switch', ['admin_id' => $target->id])
            ->assertOk()
            ->assertJsonPath('admin.id', $target->id);

        $this->postJson('/admin/auth/switch', ['email' => 'missing@ara.com'])
            ->assertStatus(422);
    }
}
