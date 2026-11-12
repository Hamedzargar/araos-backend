<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BundleBadge;
use App\Models\BundleTag;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TagBadgeCrudTest extends TestCase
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

    public function test_bundle_tag_can_be_updated_and_deleted(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $tag = BundleTag::create(['name' => 'Old Tag', 'slug' => 'old-tag']);

        $this->putJson("/admin/bundle-tags/{$tag->id}", ['name' => 'New Tag'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Tag');

        $this->assertDatabaseHas('bundle_tags', ['id' => $tag->id, 'name' => 'New Tag', 'slug' => 'new-tag']);

        $this->deleteJson("/admin/bundle-tags/{$tag->id}")->assertNoContent();

        $this->assertDatabaseMissing('bundle_tags', ['id' => $tag->id]);
    }

    public function test_bundle_badge_can_be_updated_and_deleted(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $badge = BundleBadge::create(['name' => 'Old Badge', 'slug' => 'old-badge']);

        $this->putJson("/admin/bundle-badges/{$badge->id}", [
            'name' => 'New Badge',
            'color' => '#123456',
            'icon' => 'star',
        ])->assertOk();

        $this->assertDatabaseHas('bundle_badges', [
            'id' => $badge->id,
            'name' => 'New Badge',
            'slug' => 'new-badge',
            'color' => '#123456',
            'icon' => 'star',
        ]);

        $this->deleteJson("/admin/bundle-badges/{$badge->id}")->assertNoContent();

        $this->assertDatabaseMissing('bundle_badges', ['id' => $badge->id]);
    }
}
