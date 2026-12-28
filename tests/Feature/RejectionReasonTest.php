<?php

namespace Tests\Feature;

use App\Http\Requests\Lead\RejectLeadRequest;
use App\Models\Admin;
use App\Models\RejectionReason;
use Database\Seeders\RejectionReasonSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RejectionReasonTest extends TestCase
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

    public function test_index_lists_reasons_filtered_by_context_ordered_by_sort_order(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        RejectionReason::create(['context' => 'supplier', 'title' => 'مدارک ناقص است', 'sort_order' => 2]);
        RejectionReason::create(['context' => 'supplier', 'title' => 'اطلاعات مالی نامعتبر', 'sort_order' => 1]);
        RejectionReason::create(['context' => 'lead', 'title' => 'دلیل لید']);

        $this->getJson('/admin/rejection-reasons?context=supplier')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'اطلاعات مالی نامعتبر')
            ->assertJsonPath('data.0.sort_order', 1)
            ->assertJsonPath('data.1.title', 'مدارک ناقص است');
    }

    public function test_index_excludes_soft_deleted_reasons(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        RejectionReason::create(['context' => 'supplier', 'title' => 'فعال']);
        $deleted = RejectionReason::create(['context' => 'supplier', 'title' => 'حذف‌شده']);
        $deleted->delete();

        $this->getJson('/admin/rejection-reasons?context=supplier')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'فعال');
    }

    public function test_index_filters_by_is_active(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        RejectionReason::create(['context' => 'supplier', 'title' => 'فعال']);
        RejectionReason::create(['context' => 'supplier', 'title' => 'غیرفعال', 'is_active' => false]);

        $this->getJson('/admin/rejection-reasons?context=supplier&is_active=true')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'فعال');
    }

    public function test_store_creates_reason(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/rejection-reasons', [
            'context' => 'supplier',
            'title' => 'مدارک ناقص است',
            'sort_order' => 3,
        ])
            ->assertCreated()
            ->assertJsonPath('data.rejection_reason.title', 'مدارک ناقص است')
            ->assertJsonPath('data.rejection_reason.sort_order', 3);

        $this->assertDatabaseHas('rejection_reasons', [
            'context' => 'supplier',
            'title' => 'مدارک ناقص است',
            'is_active' => true,
            'sort_order' => 3,
        ]);
    }

    public function test_update_renames_and_deactivates_reason(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $reason = RejectionReason::create(['context' => 'supplier', 'title' => 'قدیمی']);

        $this->putJson("/admin/rejection-reasons/{$reason->id}", [
            'title' => 'به‌روزرسانی',
            'is_active' => false,
            'sort_order' => 5,
            'context' => 'lead',
        ])->assertOk();

        $this->assertDatabaseHas('rejection_reasons', [
            'id' => $reason->id,
            'context' => 'supplier',
            'title' => 'به‌روزرسانی',
            'is_active' => false,
            'sort_order' => 5,
        ]);
    }

    public function test_destroy_soft_deletes_reason(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $reason = RejectionReason::create(['context' => 'supplier', 'title' => 'موقت']);

        $this->deleteJson("/admin/rejection-reasons/{$reason->id}")->assertNoContent();

        $this->assertSoftDeleted('rejection_reasons', ['id' => $reason->id]);
    }

    public function test_soft_deleted_reason_cannot_be_used_for_new_rejections(): void
    {
        $reason = RejectionReason::create(['context' => 'lead', 'title' => 'حذف‌شده']);
        $reason->delete();

        $validator = Validator::make(
            ['rejection_reason_id' => $reason->id],
            (new RejectLeadRequest)->rules(),
        );

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('rejection_reason_id', $validator->errors()->toArray());
    }

    public function test_seeder_provides_product_related_not_interested_reasons(): void
    {
        $this->seed(RejectionReasonSeeder::class);

        $titles = RejectionReason::query()
            ->where('context', 'lead_not_interested')
            ->where('is_active', true)
            ->pluck('title')
            ->all();

        $this->assertContains('محصولات تنوع ندارد', $titles);
        $this->assertContains('قیمت محصولات مناسب نیست', $titles);
        $this->assertContains('کیفیت محصولات مناسب نیست', $titles);
        $this->assertContains('محصولات مورد نیاز موجود نیست', $titles);
        $this->assertContains('محصولات با نیاز مشتری مطابقت ندارد', $titles);
        $this->assertNotContains('مشتری علاقه‌ای به ادامه ندارد', $titles);
    }

    public function test_seeder_deactivates_stale_not_interested_reasons(): void
    {
        $stale = RejectionReason::create([
            'context' => 'lead_not_interested',
            'title' => 'دلیل قدیمی',
            'is_active' => true,
        ]);

        $this->seed(RejectionReasonSeeder::class);

        $this->assertDatabaseHas('rejection_reasons', [
            'id' => $stale->id,
            'is_active' => false,
        ]);
    }
}
