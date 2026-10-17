<?php

namespace Tests\Feature;

use App\Enums\Weekday;
use App\Models\Admin;
use App\Models\ShowroomRule;
use App\Models\ShowroomSlot;
use App\Support\JalaliDate;
use App\Support\ShowroomScheduleGenerator;
use Carbon\Carbon;
use Database\Seeders\ShowroomWeekdayHoursSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ShowroomScheduleTest extends TestCase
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

    protected function nextOpenDate(): Carbon
    {
        for ($i = 0; $i < 10; $i++) {
            $date = Carbon::today()->addDays($i);

            if (! in_array(Weekday::fromCarbon($date), [Weekday::Thursday, Weekday::Friday], true)) {
                return $date;
            }
        }

        return Carbon::today();
    }

    protected function nextClosedDate(): Carbon
    {
        for ($i = 0; $i < 10; $i++) {
            $date = Carbon::today()->addDays($i);

            if (Weekday::fromCarbon($date) === Weekday::Friday) {
                return $date;
            }
        }

        return Carbon::today();
    }

    public function test_weekly_hours_endpoint_and_generation(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $this->seed(ShowroomWeekdayHoursSeeder::class);

        $this->getJson('/admin/showroom/weekly-hours')
            ->assertOk()
            ->assertJsonCount(7, 'data');

        $this->putJson('/admin/showroom/weekly-hours', [
            'days' => [
                ['weekday' => 0, 'is_open' => true, 'start_time' => '09:00', 'end_time' => '12:00'],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('showroom_slots', ['status' => 'available']);
    }

    public function test_holiday_rule_marks_the_day(): void
    {
        $this->seed(ShowroomWeekdayHoursSeeder::class);
        $date = $this->nextOpenDate();
        $jDate = JalaliDate::toJalali($date, 'Y/m/d');

        ShowroomRule::create([
            'start_date' => $jDate,
            'behavior' => 'holiday',
            'is_active' => true,
            'priority' => 10,
        ]);

        (new ShowroomScheduleGenerator)->generate(7);

        $this->assertDatabaseHas('showroom_slots', ['date' => $jDate, 'status' => 'holiday']);
    }

    public function test_blocked_window_blocks_the_slots(): void
    {
        $this->seed(ShowroomWeekdayHoursSeeder::class);
        $date = $this->nextOpenDate();
        $jDate = JalaliDate::toJalali($date, 'Y/m/d');

        ShowroomRule::create([
            'start_date' => $jDate,
            'end_date' => $jDate,
            'start_time' => '12:00',
            'end_time' => '13:00',
            'behavior' => 'blocked',
            'is_active' => true,
            'priority' => 10,
        ]);

        (new ShowroomScheduleGenerator)->generate(7);

        $this->assertDatabaseHas('showroom_slots', ['date' => $jDate, 'start_time' => '12:00', 'status' => 'blocked']);
    }

    public function test_open_window_extends_the_day_beyond_the_weekly_template(): void
    {
        $this->seed(ShowroomWeekdayHoursSeeder::class);
        $date = $this->nextOpenDate();
        $jDate = JalaliDate::toJalali($date, 'Y/m/d');

        ShowroomRule::create([
            'start_date' => $jDate,
            'end_date' => $jDate,
            'start_time' => '17:00',
            'end_time' => '19:00',
            'behavior' => 'open',
            'is_active' => true,
            'priority' => 10,
        ]);

        (new ShowroomScheduleGenerator)->generate(7);

        $this->assertDatabaseHas('showroom_slots', ['date' => $jDate, 'start_time' => '17:00', 'status' => 'available']);
        $this->assertDatabaseHas('showroom_slots', ['date' => $jDate, 'start_time' => '18:00', 'status' => 'available']);
    }

    public function test_open_exception_opens_a_closed_day(): void
    {
        $this->seed(ShowroomWeekdayHoursSeeder::class);
        $date = $this->nextClosedDate();
        $jDate = JalaliDate::toJalali($date, 'Y/m/d');

        ShowroomRule::create([
            'start_date' => $jDate,
            'behavior' => 'open',
            'is_active' => true,
            'priority' => 10,
        ]);

        (new ShowroomScheduleGenerator)->generate(10);

        $this->assertDatabaseHas('showroom_slots', ['date' => $jDate, 'status' => 'available']);
    }

    public function test_regeneration_preserves_booked_slots(): void
    {
        $this->seed(ShowroomWeekdayHoursSeeder::class);

        (new ShowroomScheduleGenerator)->generate(7);

        $slot = ShowroomSlot::where('status', 'available')->firstOrFail();
        $slot->update(['status' => 'booked']);

        (new ShowroomScheduleGenerator)->generate(7);

        $this->assertDatabaseHas('showroom_slots', ['id' => $slot->id, 'status' => 'booked']);
    }

    public function test_default_horizon_generates_only_two_weeks(): void
    {
        $this->seed(ShowroomWeekdayHoursSeeder::class);

        (new ShowroomScheduleGenerator)->generate();

        $limit = JalaliDate::toJalali(Carbon::today()->addDays(13), 'Y/m/d');

        $this->assertGreaterThan(0, ShowroomSlot::count());
        $this->assertSame(0, ShowroomSlot::where('date', '>', $limit)->count());
    }

    public function test_rules_crud_routes(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $this->seed(ShowroomWeekdayHoursSeeder::class);

        $this->postJson('/admin/showroom/rules', [
            'title' => 'تعطیل رسمی',
            'start_date' => '1405/07/23',
            'behavior' => 'holiday',
        ])->assertOk()->assertJsonPath('data.behavior', 'holiday');

        $rule = ShowroomRule::firstOrFail();

        $this->putJson("/admin/showroom/rules/{$rule->id}", ['priority' => 5])
            ->assertOk()
            ->assertJsonPath('data.priority', 5);

        $this->deleteJson("/admin/showroom/rules/{$rule->id}")->assertNoContent();
        $this->assertDatabaseMissing('showroom_rules', ['id' => $rule->id]);
    }

    public function test_rule_creation_defaults_priority_and_active_when_null(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $this->seed(ShowroomWeekdayHoursSeeder::class);

        $this->postJson('/admin/showroom/rules', [
            'title' => 'تست ۱',
            'start_date' => '1405/07/25',
            'end_date' => '1405/07/27',
            'start_time' => '12:00',
            'end_time' => '14:00',
            'behavior' => 'blocked',
            'priority' => null,
            'is_active' => null,
        ])
            ->assertOk()
            ->assertJsonPath('data.priority', 0)
            ->assertJsonPath('data.is_active', true);
    }

    public function test_slot_creation_defaults_status_when_null(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/showroom-slots', [
            'date' => '1405/07/25',
            'start_time' => '09:00',
            'end_time' => '10:00',
            'status' => null,
        ])->assertOk();

        $this->assertDatabaseHas('showroom_slots', ['date' => '1405/07/25', 'start_time' => '09:00', 'status' => 'available']);
    }
}
