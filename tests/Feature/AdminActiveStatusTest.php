<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminActiveStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function makeSuperAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'super'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    public function test_inactive_admin_is_rejected_with_401(): void
    {
        $admin = Admin::create([
            'first_name' => 'Inactive',
            'last_name' => 'Admin',
            'email' => 'inactive@example.com',
            'password' => bcrypt('password'),
            'is_active' => false,
        ]);

        $this->actingAs($admin, 'admin-api')
            ->getJson('/admin/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('message', 'حساب کاربری غیرفعال است.');

        $this->actingAs($admin, 'admin-api')
            ->getJson('/admin/products')
            ->assertStatus(401);
    }

    public function test_active_admin_can_access_admin_api(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin-api')
            ->getJson('/admin/auth/me')
            ->assertOk();
    }

    public function test_store_defaults_is_active_to_true_and_maps_status(): void
    {
        $actor = $this->makeSuperAdmin();
        $this->actingAs($actor, 'admin-api');

        $this->postJson('/admin/admins', [
            'first_name' => 'New',
            'last_name' => 'Admin',
            'email' => 'new-admin@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])
            ->assertCreated()
            ->assertJsonPath('admin.is_active', true)
            ->assertJsonPath('admin.status', 'active');

        $this->postJson('/admin/admins', [
            'first_name' => 'Suspended',
            'last_name' => 'Admin',
            'email' => 'suspended-admin@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'status' => 'suspended',
        ])
            ->assertCreated()
            ->assertJsonPath('admin.is_active', false)
            ->assertJsonPath('admin.status', 'suspended');
    }

    public function test_admin_cannot_deactivate_self(): void
    {
        $actor = $this->makeSuperAdmin();
        $this->actingAs($actor, 'admin-api');

        $this->putJson("/admin/admins/{$actor->id}", ['status' => 'suspended'])
            ->assertStatus(403);

        $this->assertTrue($actor->fresh()->is_active);
    }

    public function test_deactivating_admin_revokes_tokens(): void
    {
        $actor = $this->makeSuperAdmin();
        $target = Admin::create([
            'first_name' => 'Target',
            'last_name' => 'Admin',
            'email' => 'target@example.com',
            'password' => bcrypt('password'),
        ]);
        $target->createToken('test');

        $this->assertSame(1, $target->tokens()->count());

        $this->actingAs($actor, 'admin-api')
            ->postJson("/admin/admins/{$target->id}/toggle-active")
            ->assertOk();

        $this->assertFalse($target->fresh()->is_active);
        $this->assertSame(0, $target->tokens()->count());
    }
}
