<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BundleCategory;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BundleCategoryTest extends TestCase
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

    public function test_update_updates_the_bound_category(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $category = BundleCategory::create(['name' => 'قدیمی', 'slug' => 'old']);

        $this->putJson("/admin/bundle-categories/{$category->id}", [
            'name' => 'پکیج‌های بسته‌بندی',
            'slug' => 'packaging-packages',
            'parent_id' => null,
        ])
            ->assertOk()
            ->assertJsonPath('category.id', $category->id)
            ->assertJsonPath('category.name', 'پکیج‌های بسته‌بندی');

        $this->assertDatabaseHas('bundle_categories', [
            'id' => $category->id,
            'name' => 'پکیج‌های بسته‌بندی',
        ]);

        $this->assertNotSame('old', $category->fresh()->slug);
    }

    public function test_destroy_deletes_the_bound_category(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $category = BundleCategory::create(['name' => 'موقت', 'slug' => 'temp']);

        $this->deleteJson("/admin/bundle-categories/{$category->id}")->assertOk();

        $this->assertDatabaseMissing('bundle_categories', ['id' => $category->id]);
    }
}
