<?php

namespace Tests\Feature;

use App\Enums\SupplierStatus;
use App\Models\Admin;
use App\Models\RejectionReason;
use App\Models\Supplier;
use App\Models\SupplierCategory;
use App\Models\SupplierWorkArea;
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

    protected function makeSupplierReason(): RejectionReason
    {
        return RejectionReason::create([
            'context' => 'supplier',
            'title' => 'مدارک معتبر نیست',
            'is_active' => true,
        ]);
    }

    public function test_create_supplier_starts_pending_approval(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending_approval')
            ->assertJsonPath('data.is_approved', false);

        $supplier = Supplier::firstOrFail();
        $this->assertSame(SupplierStatus::PendingApproval->value, $supplier->status->value);
        $this->assertFalse($supplier->is_approved);
    }

    public function test_create_accepts_is_active(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload(['is_active' => false]))
            ->assertCreated()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('suppliers', ['is_active' => false]);
    }

    public function test_update_accepts_is_active(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();
        $supplier = Supplier::firstOrFail();

        $this->putJson("/admin/suppliers/{$supplier->id}", $this->wizardPayload(['is_active' => false]))
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertFalse($supplier->fresh()->is_active);
    }

    public function test_update_null_is_active_keeps_current_value(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload(['is_active' => false]))->assertCreated();
        $supplier = Supplier::firstOrFail();

        $this->putJson("/admin/suppliers/{$supplier->id}", $this->wizardPayload(['is_active' => null]))
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertFalse($supplier->fresh()->is_active);
    }

    public function test_approve_supplier_marks_approved(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();
        $supplier = Supplier::firstOrFail();

        $this->postJson("/admin/suppliers/{$supplier->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.is_approved', true);

        $fresh = $supplier->fresh();
        $this->assertTrue($fresh->is_approved);
        $this->assertSame(SupplierStatus::Approved->value, $fresh->status->value);
    }

    public function test_approve_requires_assigned_admin(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload(['assigned_admin_id' => null]))->assertCreated();
        $supplier = Supplier::firstOrFail();

        $this->postJson("/admin/suppliers/{$supplier->id}/approve")
            ->assertStatus(422)
            ->assertJsonValidationErrors('assigned_admin_id');
    }

    public function test_approve_accepts_assigned_admin_id(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload(['assigned_admin_id' => null]))->assertCreated();
        $supplier = Supplier::firstOrFail();
        $officer = $this->makeSupplyOfficer();

        $this->postJson("/admin/suppliers/{$supplier->id}/approve", [
            'assigned_admin_id' => $officer->id,
        ])->assertOk();

        $this->assertSame($officer->id, $supplier->fresh()->assigned_admin_id);
        $this->assertTrue($supplier->fresh()->is_approved);
    }

    public function test_reject_supplier_saves_reason_and_notes(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();
        $supplier = Supplier::firstOrFail();
        $reason = $this->makeSupplierReason();

        $this->postJson("/admin/suppliers/{$supplier->id}/reject", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'مدارک هویتی ناقص است.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.is_approved', false)
            ->assertJsonPath('data.rejection_reason_id', $reason->id)
            ->assertJsonPath('data.rejection_reason_title', $reason->title)
            ->assertJsonPath('data.rejection_notes', 'مدارک هویتی ناقص است.');

        $fresh = $supplier->fresh();
        $this->assertFalse($fresh->is_approved);
        $this->assertSame(SupplierStatus::Rejected->value, $fresh->status->value);
        $this->assertSame($reason->id, $fresh->rejection_reason_id);
    }

    public function test_reject_requires_active_supplier_reason(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();
        $supplier = Supplier::firstOrFail();

        $this->postJson("/admin/suppliers/{$supplier->id}/reject", [
            'rejection_reason_id' => 999999,
        ])->assertStatus(422)->assertJsonValidationErrors('rejection_reason_id');
    }

    public function test_updating_supplier_resets_approval(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();
        $supplier = Supplier::firstOrFail();
        $reason = $this->makeSupplierReason();

        $this->postJson("/admin/suppliers/{$supplier->id}/reject", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'مدارک ناقص است.',
        ])->assertOk();

        $this->putJson("/admin/suppliers/{$supplier->id}", $this->wizardPayload([
            'legal_name' => 'شرکت ویرایش‌شده',
        ]))->assertOk();

        $fresh = $supplier->fresh();
        $this->assertSame(SupplierStatus::PendingApproval->value, $fresh->status->value);
        $this->assertFalse($fresh->is_approved);
        $this->assertNull($fresh->rejection_reason_id);
        $this->assertNull($fresh->rejection_reason_title);
        $this->assertNull($fresh->rejection_notes);
    }

    public function test_completion_only_update_keeps_approval(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();
        $supplier = Supplier::firstOrFail();

        $this->postJson("/admin/suppliers/{$supplier->id}/approve")->assertOk();

        $this->putJson("/admin/suppliers/{$supplier->id}", [
            'mode' => 'completion',
            'assigned_admin_id' => $supplier->assigned_admin_id,
            'supplier_sepidar_code' => 'SEP-9999',
            'economic_code' => '999999999',
            'landline' => '021-99999999',
            'warehouse_address' => 'تهران، آدرس جدید انبار',
            'financial_manager_name' => 'مدیر مالی جدید',
            'financial_manager_mobile' => '09120000009',
            'bank_accounts' => [[
                'bank_name' => 'بانک ملی',
                'account_holder' => 'شرکت نمونه',
                'account_number' => '9876543210',
                'card_number' => '6037990000000000',
                'sheba_number' => 'IR000000000000000000000000',
            ]],
        ])->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.is_approved', true);

        $fresh = $supplier->fresh();
        $this->assertSame(SupplierStatus::Approved->value, $fresh->status->value);
        $this->assertTrue($fresh->is_approved);
        $this->assertSame('999999999', $fresh->economic_code);
    }

    public function test_completion_mode_update_recomputes_profile_completed(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $category = SupplierCategory::create(['name' => 'بسته‌بندی', 'slug' => 'bastebandi']);
        $area = SupplierWorkArea::create(['name' => 'تولید مقوا', 'slug' => 'tolyd-mkoa']);

        $this->postJson('/admin/suppliers', $this->wizardPayload([
            'category_ids' => [$category->id],
            'work_area_ids' => [$area->id],
        ]))->assertCreated();

        $supplier = Supplier::firstOrFail();
        $this->assertFalse($supplier->is_profile_completed);

        $this->postJson("/admin/suppliers/{$supplier->id}/approve")->assertOk();

        $this->putJson("/admin/suppliers/{$supplier->id}", [
            'mode' => 'completion',
            'assigned_admin_id' => $supplier->assigned_admin_id,
            'supplier_sepidar_code' => 'SEP-0001',
            'landline' => '021-12345678',
            'warehouse_address' => 'تهران، شهرک صنعتی نمونه',
            'financial_manager_name' => 'رضا کریمی',
            'financial_manager_mobile' => '09120000001',
            'bank_accounts' => [[
                'bank_name' => 'بانک ملت',
                'account_holder' => 'شرکت نمونه',
                'account_number' => '1234567890',
                'card_number' => '6037991234567890',
                'sheba_number' => 'IR123456789012345678901234',
            ]],
        ])->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.is_profile_completed', true);

        $this->assertTrue($supplier->fresh()->is_profile_completed);
    }

    public function test_bank_account_endpoint_recomputes_profile_completed(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $category = SupplierCategory::create(['name' => 'بسته‌بندی', 'slug' => 'bastebandi']);
        $area = SupplierWorkArea::create(['name' => 'تولید مقوا', 'slug' => 'tolyd-mkoa']);

        $this->postJson('/admin/suppliers', $this->wizardPayload([
            'category_ids' => [$category->id],
            'work_area_ids' => [$area->id],
            'supplier_sepidar_code' => 'SEP-0002',
            'landline' => '021-12345678',
            'warehouse_address' => 'تهران، شهرک صنعتی نمونه',
            'financial_manager_name' => 'رضا کریمی',
            'financial_manager_mobile' => '09120000001',
        ]))->assertCreated();

        $supplier = Supplier::firstOrFail();
        $this->assertFalse($supplier->is_profile_completed);

        $this->postJson("/admin/suppliers/{$supplier->id}/bank-accounts", [
            'bank_name' => 'بانک ملت',
            'account_holder' => 'شرکت نمونه',
            'account_number' => '1234567890',
            'card_number' => '6037991234567890',
            'sheba_number' => 'IR123456789012345678901234',
        ])->assertCreated();

        $this->assertTrue($supplier->fresh()->is_profile_completed);
    }

    public function test_approve_rejected_supplier_is_blocked(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();
        $supplier = Supplier::firstOrFail();
        $reason = $this->makeSupplierReason();

        $this->postJson("/admin/suppliers/{$supplier->id}/reject", [
            'rejection_reason_id' => $reason->id,
        ])->assertOk();

        $this->postJson("/admin/suppliers/{$supplier->id}/approve")
            ->assertStatus(422);
    }
}
