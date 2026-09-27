<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BundleBadge;
use App\Models\BundleTag;
use App\Models\ProductBadge;
use App\Models\ProductTag;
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

    public function test_product_tag_can_be_updated_and_deleted(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $tag = ProductTag::create(['name' => 'Old Tag', 'slug' => 'old-tag']);

        $this->putJson("/admin/product-tags/{$tag->id}", ['name' => 'New Tag'])
            ->assertOk()
            ->assertJsonPath('tag.name', 'New Tag');

        $this->assertDatabaseHas('product_tags', ['id' => $tag->id, 'name' => 'New Tag', 'slug' => 'new-tag']);

        $this->deleteJson("/admin/product-tags/{$tag->id}")->assertOk();

        $this->assertDatabaseMissing('product_tags', ['id' => $tag->id]);
    }

    public function test_bundle_tag_can_be_updated_and_deleted(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $tag = BundleTag::create(['name' => 'Old Tag', 'slug' => 'old-tag']);

        $this->putJson("/admin/bundle-tags/{$tag->id}", ['name' => 'New Tag'])
            ->assertOk()
            ->assertJsonPath('tag.name', 'New Tag');

        $this->assertDatabaseHas('bundle_tags', ['id' => $tag->id, 'name' => 'New Tag', 'slug' => 'new-tag']);

        $this->deleteJson("/admin/bundle-tags/{$tag->id}")->assertOk();

        $this->assertDatabaseMissing('bundle_tags', ['id' => $tag->id]);
    }

    public function test_product_badge_can_be_updated_and_deleted(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $badge = ProductBadge::create(['name' => 'Old Badge', 'slug' => 'old-badge']);

        $this->putJson("/admin/product-badges/{$badge->id}", [
            'name' => 'New Badge',
            'color' => '#123456',
            'icon' => 'star',
        ])->assertOk();

        $this->assertDatabaseHas('product_badges', [
            'id' => $badge->id,
            'name' => 'New Badge',
            'slug' => 'new-badge',
            'color' => '#123456',
            'icon' => 'star',
        ]);

        $this->deleteJson("/admin/product-badges/{$badge->id}")->assertOk();

        $this->assertDatabaseMissing('product_badges', ['id' => $badge->id]);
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

        $this->deleteJson("/admin/bundle-badges/{$badge->id}")->assertOk();

        $this->assertDatabaseMissing('bundle_badges', ['id' => $badge->id]);
    }
}
