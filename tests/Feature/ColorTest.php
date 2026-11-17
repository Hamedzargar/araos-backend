<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Color;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ColorTest extends TestCase
{
    use DatabaseTruncation;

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

    public function test_index_lists_colors_ordered_by_name(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Color::create(['name' => 'سبز', 'hex' => '#00A651']);
        Color::create(['name' => 'آبی', 'hex' => '#0000FF']);

        $this->getJson('/admin/colors')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'آبی')
            ->assertJsonPath('data.0.hex', '#0000FF');
    }

    public function test_index_filters_by_is_active(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Color::create(['name' => 'فعال', 'hex' => '#FFFFFF']);
        Color::create(['name' => 'غیرفعال', 'hex' => '#000000', 'is_active' => false]);

        $this->getJson('/admin/colors?is_active=true')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'فعال');
    }

    public function test_store_creates_color(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/colors', [
            'name' => 'قرمز',
            'hex' => '#FF0000',
        ])->assertCreated();

        $this->assertDatabaseHas('colors', ['name' => 'قرمز', 'hex' => '#FF0000', 'is_active' => true]);
    }

    public function test_store_rejects_invalid_hex_and_duplicate_name(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Color::create(['name' => 'قرمز', 'hex' => '#FF0000']);

        $this->postJson('/admin/colors', ['name' => 'آبی', 'hex' => 'blue'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('hex');

        $this->postJson('/admin/colors', ['name' => 'قرمز', 'hex' => '#123456'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_update_renames_and_deactivates_color(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $color = Color::create(['name' => 'قدیمی', 'hex' => '#111111']);

        $this->putJson("/admin/colors/{$color->id}", [
            'name' => 'جدید',
            'hex' => '#222222',
            'is_active' => false,
        ])->assertOk();

        $this->assertDatabaseHas('colors', ['id' => $color->id, 'name' => 'جدید', 'hex' => '#222222', 'is_active' => false]);
    }

    public function test_destroy_deletes_color(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $color = Color::create(['name' => 'موقت', 'hex' => '#ABCDEF']);

        $this->deleteJson("/admin/colors/{$color->id}")->assertNoContent();

        $this->assertDatabaseMissing('colors', ['id' => $color->id]);
    }
}
