<?php

namespace Tests\Feature;

use App\Events\RoleAssigned;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\NotificationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(string $email = 'actor@example.com'): Admin
    {
        return Admin::create([
            'first_name' => 'Actor',
            'last_name' => 'Admin',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);
    }

    protected function makeUser(string $phone = '09120000001'): User
    {
        return User::create([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'phone_number' => $phone,
            'email' => "john{$phone}@example.com",
            'password' => bcrypt('password'),
        ]);
    }

    public function test_audit_row_created_on_update_with_before_and_after(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser();

        $this->actingAs($admin, 'admin-api');

        $user->update(['first_name' => 'Jane']);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.updated',
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'actor_id' => $admin->id,
            'actor_type' => Admin::class,
        ]);

        $log = AuditLog::where('action', 'user.updated')->firstOrFail();

        $this->assertSame('John', $log->before['first_name']);
        $this->assertSame('Jane', $log->after['first_name']);
        $this->assertSame('Doe', $log->after['last_name']);
    }

    public function test_audit_row_written_after_commit_for_created_models(): void
    {
        $this->makeAdmin();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.created',
            'subject_type' => Admin::class,
        ]);
    }

    public function test_audit_logs_are_append_only(): void
    {
        $log = AuditLog::create([
            'action' => 'test.action',
            'created_at' => now(),
        ]);

        $this->expectException(\LogicException::class);

        $log->update(['action' => 'tampered']);
    }

    public function test_actor_not_notified_about_own_action(): void
    {
        app(NotificationSettings::class)->update('role_assigned', true);

        $actor = $this->makeAdmin('actor@example.com');
        $target = $this->makeAdmin('target@example.com');

        // Self-assignment: actor == target -> no notification (rule 6)
        event(new RoleAssigned($actor, $actor, 'manager', 1));
        $this->assertSame(0, $actor->notifications()->count());

        // Assignment to someone else -> target is notified
        event(new RoleAssigned($target, $actor, 'manager', 1));
        $this->assertSame(1, $target->notifications()->count());
        $this->assertSame(0, $actor->notifications()->count());
    }

    public function test_admin_can_filter_audit_logs_by_actor_action_date(): void
    {
        $role = Role::create(['name' => 'super-admin', 'guard_name' => 'admin-api']);
        $admin = $this->makeAdmin('super@example.com');
        $admin->assignRole($role);

        // Clear the auto-generated 'admin.created' row from setup so counts are deterministic.
        AuditLog::query()->delete();

        AuditLog::create(['action' => 'product.created', 'actor_id' => 1, 'created_at' => now()->subDays(2)]);
        AuditLog::create(['action' => 'product.updated', 'actor_id' => 2, 'created_at' => now()->subDays(1)]);
        AuditLog::create(['action' => 'user.deleted', 'actor_id' => 1, 'created_at' => now()]);

        $this->actingAs($admin, 'admin-api');

        $this->getJson('/admin/audit-logs?action=product.updated')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'product.updated');

        $this->getJson('/admin/audit-logs?actor_id=1')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/admin/audit-logs?from='.now()->subDays(2)->toDateString().'&to='.now()->toDateString())
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure(['data', 'meta' => ['total', 'current_page', 'last_page']]);
    }

    public function test_non_super_admin_cannot_access_audit_logs(): void
    {
        $admin = $this->makeAdmin(); // no super-admin role

        $this->actingAs($admin, 'admin-api');

        $this->getJson('/admin/audit-logs')->assertForbidden();
    }

    public function test_regular_user_cannot_access_audit_logs(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user, 'sanctum');

        $this->getJson('/admin/audit-logs')->assertUnauthorized();
    }
}
