<?php

namespace Tests\Feature;

use App\Enums\ApprovalRequestStatus;
use App\Enums\ApprovalRequestStepStatus;
use App\Enums\SupplierStatus;
use App\Models\Admin;
use App\Models\ApprovalRequest;
use App\Models\Department;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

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

    protected function makeSupplyOfficer(): Admin
    {
        $permission = Permission::firstOrCreate([
            'name' => 'supply.officer',
            'guard_name' => 'admin-api',
        ]);

        $admin = Admin::firstOrCreate(
            ['email' => 'officer@example.com'],
            [
                'first_name' => 'Supply',
                'last_name' => 'Officer',
                'password' => bcrypt('password'),
            ],
        );

        $admin->givePermissionTo($permission);

        return $admin;
    }

    protected function wizardPayload(array $overrides = []): array
    {
        return array_merge([
            'nature' => 'legal',
            'legal_name' => 'شرکت نمونه',
            'contact_name' => 'علی رضایی',
            'head_office_address' => 'تهران، خیابان نمونه، پلاک ۱',
            'contact_mobile' => '09120000000',
            'registration_number' => '12345',
            'national_id' => '111111111111',
            'economic_code' => '222222222',
            'assigned_admin_id' => $this->makeSupplyOfficer()->id,
            'work_area_ids' => [],
            'connected_goods' => [],
            'documents' => [],
        ], $overrides);
    }

    public function test_create_supplier_creates_pending_approval_request_with_steps(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload([
            'request_type' => 'registration',
        ]))->assertCreated();

        $supplier = Supplier::firstOrFail();
        $this->assertSame(SupplierStatus::PendingApproval->value, $supplier->status->value);

        $request = ApprovalRequest::firstOrFail();
        $this->assertSame('supplier', $request->context);
        $this->assertSame($supplier->id, $request->approvable_id);
        $this->assertSame('registration', $request->request_type);
        $this->assertSame(ApprovalRequestStatus::Pending->value, $request->status->value);
        $this->assertSame(3, $request->steps()->count());

        $steps = $request->steps()->orderBy('step_order')->get();
        $this->assertSame(1, $steps[0]->step_order);
        $this->assertSame(ApprovalRequestStepStatus::Pending->value, $steps[0]->status->value);
        $this->assertSame(3, $steps[2]->step_order);
    }

    public function test_supply_department_is_auto_created_and_used(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();

        $supply = Department::where('slug', 'supply')->firstOrFail();
        $this->assertSame('تأمین', $supply->name);

        $request = ApprovalRequest::firstOrFail();
        $this->assertSame($supply->id, $request->department_id);
    }

    public function test_existing_supply_department_is_reused(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $existing = Department::create([
            'name' => 'تأمین',
            'slug' => 'supply',
            'is_active' => true,
        ]);

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();

        $this->assertSame(1, Department::where('slug', 'supply')->count());
        $this->assertSame($existing->id, ApprovalRequest::firstOrFail()->department_id);
    }

    public function test_supplier_is_locked_while_approval_is_pending(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();

        $supplier = Supplier::firstOrFail();
        $this->assertTrue($supplier->isLocked());
    }

    public function test_creation_is_recorded_in_audit_log(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();

        $this->assertDatabaseHas('audit_logs', ['action' => 'supplier.created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'approval-request.created']);
    }

    public function test_store_response_includes_approval_request_with_steps(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending_approval')
            ->assertJsonPath('data.approval_request.status', 'pending')
            ->assertJsonCount(3, 'data.approval_request.steps')
            ->assertJsonPath('data.approval_request.steps.0.step_order', 1);
    }

    public function test_updating_supplier_resets_approval_request(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();

        $supplier = Supplier::firstOrFail();
        $request = ApprovalRequest::firstOrFail();

        $decisions = $request->steps()->get()->map(fn ($step) => [
            'step_id' => $step->id,
            'action' => 'approve',
        ])->all();

        $this->postJson("/admin/approval-requests/{$request->id}/decide", [
            'decisions' => $decisions,
        ])->assertOk();

        $this->assertSame(SupplierStatus::Approved->value, $supplier->fresh()->status->value);

        $this->putJson("/admin/suppliers/{$supplier->id}", $this->wizardPayload([
            'name' => 'تأمین‌کننده ویرایش‌شده',
        ]))->assertOk();

        $this->assertSame(SupplierStatus::PendingApproval->value, $supplier->fresh()->status->value);
        $this->assertSame(ApprovalRequestStatus::Pending->value, $request->fresh()->status->value);
        $this->assertSame(0, $request->steps()->where('status', 'approved')->count());
    }

    public function test_approval_requests_index_returns_list_with_department(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();
        $request = ApprovalRequest::firstOrFail();

        $this->getJson('/admin/approval-requests')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $request->id)
            ->assertJsonPath('data.0.request_code', $request->request_code)
            ->assertJsonPath('data.0.context', 'supplier')
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.department.slug', 'supply');
    }

    public function test_approval_requests_index_filters_by_status(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();

        $this->getJson('/admin/approval-requests?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/admin/approval-requests?status=approved')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_approval_request_show_returns_steps(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();
        $request = ApprovalRequest::firstOrFail();
        $supplier = Supplier::firstOrFail();

        $this->getJson("/admin/approval-requests/{$request->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $request->id)
            ->assertJsonPath('data.department.slug', 'supply')
            ->assertJsonPath('data.approvable.id', $supplier->id)
            ->assertJsonPath('data.approvable.name', 'شرکت نمونه')
            ->assertJsonCount(3, 'data.steps')
            ->assertJsonPath('data.steps.0.step_title', 'اطلاعات هویتی')
            ->assertJsonPath('data.steps.0.fields.0', 'nature')
            ->assertJsonCount(9, 'data.steps.0.fields')
            ->assertJsonPath('data.steps.2.fields.0', 'financial_manager_name');
    }
}
