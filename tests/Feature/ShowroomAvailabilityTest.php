<?php

namespace Tests\Feature;

use App\Enums\Weekday;
use App\Models\Admin;
use App\Models\ShowroomSlot;
use App\Support\JalaliDate;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ShowroomAvailabilityTest extends TestCase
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

    public function test_availability_returns_days_with_slots_and_free_count(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $date = '1405/07/25';

        ShowroomSlot::create(['date' => $date, 'start_time' => '09:00', 'end_time' => '10:00', 'status' => 'available']);
        ShowroomSlot::create(['date' => $date, 'start_time' => '10:00', 'end_time' => '11:00', 'status' => 'booked']);
        ShowroomSlot::create(['date' => $date, 'start_time' => '11:00', 'end_time' => '12:00', 'status' => 'blocked']);

        $expectedWeekday = Weekday::fromCarbon(
            JalaliDate::toGregorian($date, 'Y/m/d')->setTimezone('Asia/Tehran')
        )->label();

        $this->getJson("/admin/showroom-slots/availability?from={$date}&days=1")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.date', $date)
            ->assertJsonPath('data.0.week_day', $expectedWeekday)
            ->assertJsonPath('data.0.is_holiday', false)
            ->assertJsonPath('data.0.is_closed', false)
            ->assertJsonPath('data.0.free_count', 1)
            ->assertJsonCount(3, 'data.0.slots')
            ->assertJsonPath('data.0.slots.0.status', 'available')
            ->assertJsonPath('data.0.slots.1.status', 'booked')
            ->assertJsonPath('data.0.slots.2.status', 'blocked');
    }

    public function test_holiday_day_is_flagged_and_omits_holiday_slots(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $date = '1405/07/25';

        ShowroomSlot::create(['date' => $date, 'start_time' => '09:00', 'end_time' => '10:00', 'status' => 'holiday']);
        ShowroomSlot::create(['date' => $date, 'start_time' => '10:00', 'end_time' => '11:00', 'status' => 'holiday']);

        $this->getJson("/admin/showroom-slots/availability?from={$date}&days=1")
            ->assertOk()
            ->assertJsonPath('data.0.is_holiday', true)
            ->assertJsonPath('data.0.is_closed', false)
            ->assertJsonPath('data.0.free_count', 0)
            ->assertJsonCount(0, 'data.0.slots');
    }

    public function test_day_without_slots_is_closed(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->getJson('/admin/showroom-slots/availability?from=1405/07/25&days=1')
            ->assertOk()
            ->assertJsonPath('data.0.is_closed', true)
            ->assertJsonPath('data.0.free_count', 0)
            ->assertJsonCount(0, 'data.0.slots');
    }

    public function test_availability_returns_requested_number_of_days_from_start(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->getJson('/admin/showroom-slots/availability?from=1405/07/25&days=5')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.date', '1405/07/25')
            ->assertJsonPath('data.4.date', '1405/07/29');
    }

    public function test_availability_validates_query_params(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->getJson('/admin/showroom-slots/availability?days=0')->assertStatus(422);
        $this->getJson('/admin/showroom-slots/availability?days=91')->assertStatus(422);
        $this->getJson('/admin/showroom-slots/availability?from=not-a-date')->assertStatus(422);
    }
}
