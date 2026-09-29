<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminPhoneTest extends TestCase
{
    use DatabaseMigrations;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Actor',
            'last_name' => 'Admin',
            'email' => 'actor@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    public function test_store_persists_and_returns_phone(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/admins', [
            'first_name' => 'New',
            'last_name' => 'Admin',
            'email' => 'new@example.com',
            'phone' => '09123456789',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])
            ->assertCreated()
            ->assertJsonPath('admin.phone', '09123456789');

        $this->assertDatabaseHas('admins', [
            'email' => 'new@example.com',
            'phone' => '09123456789',
        ]);
    }

    public function test_update_changes_phone(): void
    {
        $actor = $this->makeAdmin();
        $this->actingAs($actor, 'admin-api');

        $target = Admin::create([
            'first_name' => 'Target',
            'last_name' => 'Admin',
            'email' => 'target@example.com',
            'phone' => '09000000000',
            'password' => bcrypt('password'),
        ]);

        $this->putJson("/admin/admins/{$target->id}", ['phone' => '09999999999'])
            ->assertOk()
            ->assertJsonPath('admin.phone', '09999999999');

        $this->assertDatabaseHas('admins', ['id' => $target->id, 'phone' => '09999999999']);
    }

    public function test_index_and_me_expose_phone(): void
    {
        $actor = $this->makeAdmin();
        $actor->update(['phone' => '09121112222']);

        $this->actingAs($actor, 'admin-api');

        $this->getJson('/admin/auth/me')
            ->assertOk()
            ->assertJsonPath('admin.phone', '09121112222');
    }
}
