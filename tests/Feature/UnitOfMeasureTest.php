<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\UnitOfMeasure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UnitOfMeasureTest extends TestCase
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

    public function test_destroy_deletes_unit_of_measure(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        UnitOfMeasure::updateOrCreate(
            ['id' => UnitOfMeasure::COUNT_ID],
            ['name' => 'تعداد', 'symbol' => 'عدد'],
        );

        $uom = UnitOfMeasure::create(['name' => 'موقت', 'symbol' => 'موقت']);

        $this->deleteJson("/admin/unit-of-measures/{$uom->id}")->assertNoContent();

        $this->assertDatabaseMissing('unit_of_measures', ['id' => $uom->id]);
    }
}
