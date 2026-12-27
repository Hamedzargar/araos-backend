<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Notifications\UserLoggedInNotification;
use App\Notifications\UserLoginFailedNotification;
use App\Support\NotificationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $settings = app(NotificationSettings::class);
        $settings->update('user_logged_in', true);
        $settings->update('user_login_failed', true);
    }

    protected function makeAdmin(string $email = 'admin@example.com'): Admin
    {
        return Admin::create([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);
    }

    public function test_notification_seen_at_vs_read_at_transitions(): void
    {
        $admin = $this->makeAdmin();

        $admin->notify(new UserLoggedInNotification($admin));

        $this->actingAs($admin, 'admin-api');

        $notification = $admin->notifications()->firstOrFail();

        $this->assertNull($notification->seen_at);
        $this->assertNull($notification->read_at);

        // Mark seen (bell opened) — read_at must stay null
        $this->postJson("/admin/notifications/{$notification->id}/seen")->assertOk();

        $notification->refresh();
        $this->assertNotNull($notification->seen_at);
        $this->assertNull($notification->read_at);

        // Mark read — read_at set, seen_at already set
        $this->postJson("/admin/notifications/{$notification->id}/read")->assertOk();

        $notification->refresh();
        $this->assertNotNull($notification->read_at);
        $this->assertNotNull($notification->seen_at);
    }

    public function test_index_filters_unread_and_seen(): void
    {
        $admin = $this->makeAdmin();

        $admin->notify(new UserLoggedInNotification($admin));
        $first = $admin->notifications()->firstOrFail();

        // A second notification we will mark as read.
        $admin->notify(new UserLoggedInNotification($admin));

        $this->actingAs($admin, 'admin-api');

        // Unread filter
        $this->getJson('/admin/notifications?unread=1')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Mark the first as read -> only one unread remains
        $this->postJson("/admin/notifications/{$first->id}/read")->assertOk();

        $this->getJson('/admin/notifications?unread=1')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/admin/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.count', 1);
    }

    public function test_read_all_marks_everything_read(): void
    {
        $admin = $this->makeAdmin();

        $admin->notify(new UserLoggedInNotification($admin));
        $admin->notify(new UserLoggedInNotification($admin));

        $this->actingAs($admin, 'admin-api');

        $this->postJson('/admin/notifications/read-all')->assertOk();

        $this->assertSame(0, $admin->notifications()->whereNull('read_at')->count());
        $this->assertSame(2, $admin->notifications()->whereNotNull('read_at')->count());
    }

    public function test_delete_removes_notification(): void
    {
        $admin = $this->makeAdmin();
        $other = $this->makeAdmin('other@example.com');

        $admin->notify(new UserLoggedInNotification($admin));

        $this->actingAs($admin, 'admin-api');

        $notification = $admin->notifications()->firstOrFail();

        // Cannot touch another admin's notification
        $this->actingAs($other, 'admin-api');
        $this->postJson("/admin/notifications/{$notification->id}/read")->assertNotFound();

        $this->actingAs($admin, 'admin-api');
        $this->deleteJson("/admin/notifications/{$notification->id}")->assertOk();

        $this->assertSame(0, $admin->notifications()->count());
    }

    public function test_index_requires_authentication(): void
    {
        $this->getJson('/admin/notifications')->assertUnauthorized();
    }

    public function test_notification_dates_are_absolute_jalali_datetimes(): void
    {
        $admin = $this->makeAdmin();

        $admin->notify(new UserLoggedInNotification($admin));

        $this->actingAs($admin, 'admin-api');

        $response = $this->getJson('/admin/notifications')->assertOk();

        $this->assertMatchesRegularExpression(
            '/^\d{4}\/\d{2}\/\d{2} \d{2}:\d{2}$/',
            $response->json('data.0.created_at'),
        );
    }

    public function test_login_notifications_link_to_notifications_listing(): void
    {
        $admin = $this->makeAdmin();

        $admin->notify(new UserLoggedInNotification($admin));
        $admin->notify(new UserLoginFailedNotification($admin));

        $this->actingAs($admin, 'admin-api');

        $response = $this->getJson('/admin/notifications')->assertOk();

        $this->assertSame('/notifications', $response->json('data.0.data.action_url'));
        $this->assertSame('/notifications', $response->json('data.1.data.action_url'));
    }
}
