<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\RejectionReason;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Models\SupplierQuoteHistory;
use App\Models\UnitOfMeasure;
use App\Support\JalaliDate;
use App\Support\SupplyAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InquiryFlowTest extends TestCase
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

    protected function makeAdminWith(array $permissions): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Actor',
            'last_name' => 'Admin',
            'email' => 'actor'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin-api']);
            $admin->givePermissionTo($permission);
        }

        return $admin;
    }

    protected function makeSupplier(string $name, string $status = 'approved'): Supplier
    {
        return Supplier::create([
            'name' => $name,
            'status' => $status,
            'is_active' => true,
            'is_profile_completed' => true,
        ]);
    }

    protected function makeProduct(): Product
    {
        return Product::create([
            'name' => 'ماگ سرامیکی',
            'slug' => 'ceramic-mug-'.Str::random(4),
        ]);
    }

    protected function makeUom(): UnitOfMeasure
    {
        return UnitOfMeasure::create(['name' => 'Count', 'symbol' => 'تعداد']);
    }

    protected function attachSupplier(Product $product, Supplier $supplier, bool $primary = false): void
    {
        $product->suppliers()->attach($supplier->id, [
            'is_primary' => $primary,
            'inquiries_enabled' => true,
        ]);
    }

    protected function makeInquiry(Product $product, array $supplierIds = []): Inquiry
    {
        $inquiry = Inquiry::create([
            'product_id' => $product->id,
            'request_code' => Inquiry::generateRequestCode(),
            'status' => 'supplier_assignment',
        ]);

        foreach ($supplierIds as $supplierId) {
            $product->suppliers()->syncWithoutDetaching([
                $supplierId => ['is_primary' => false, 'inquiries_enabled' => true],
            ]);
        }

        return $inquiry;
    }

    protected function pricingPayload(UnitOfMeasure $uom, float $price = 100000): array
    {
        return [
            'can_supply' => true,
            'offered_price' => $price,
            'unit_of_measure_id' => $uom->id,
            'lead_time_ranges' => [
                ['max_quantity' => 100, 'normal_days' => 7, 'vip_days' => 3],
            ],
            'price_ttl' => '1405/06/15',
        ];
    }

    protected function pricingUrl(Inquiry $inquiry, Supplier $supplier): string
    {
        return "/admin/inquiries/{$inquiry->id}/suppliers/{$supplier->id}/pricing";
    }

    public function test_superadmin_can_act_on_pricing_only_when_supplier_has_no_specialist(): void
    {
        $super = $this->makeAdmin();
        $this->actingAs($super, 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('Unassigned Supplier');
        $inquiry = $this->makeInquiry($product, [$supplier->id]);
        $uom = $this->makeUom();

        $this->getJson("/admin/inquiries/{$inquiry->id}")
            ->assertOk()
            ->assertJsonPath('data.checklist.steps.1.key', 'pricing')
            ->assertJsonPath('data.checklist.steps.1.can_act', true);

        $this->assertTrue(SupplyAccess::canSaveInquiryPricing($super, $inquiry, $supplier));
        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom))->assertOk();

        $specialist = $this->makeAdminWith(['supply.officer']);
        $supplier->update(['assigned_admin_id' => $specialist->id]);

        $this->getJson("/admin/inquiries/{$inquiry->id}")
            ->assertOk()
            ->assertJsonPath('data.checklist.steps.1.can_act', false);

        $this->assertFalse(SupplyAccess::canSaveInquiryPricing($super, $inquiry, $supplier));
    }

    public function test_supplier_bank_returns_approved_active_suppliers(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $approved = $this->makeSupplier('تأمین‌کننده تأییدشده');
        $this->makeSupplier('تأمین‌کننده در انتظار', 'pending_approval');

        $this->getJson('/admin/supplier-bank')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $approved->id)
            ->assertJsonPath('data.0.name', 'تأمین‌کننده تأییدشده')
            ->assertJsonStructure(['data' => [['id', 'name', 'rating', 'assigned_admin']]]);
    }

    public function test_attaching_supplier_to_product_records_inquiry_activity(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = Product::create([
            'name' => 'ماگ سرامیکی',
            'slug' => 'ceramic-mug-parent-'.Str::random(4),
        ]);
        $product = Product::create([
            'name' => 'ماگ سرامیکی - مشکی',
            'slug' => 'ceramic-mug-'.Str::random(4),
            'parent_id' => $parent->id,
        ]);
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $inquiry = $this->makeInquiry($product);

        $this->postJson("/admin/suppliers/{$supplier->id}/goods", [
            'goods_ids' => [$product->id],
        ])->assertOk();

        $this->assertDatabaseHas('inquiry_activities', [
            'inquiry_id' => $inquiry->id,
            'type' => 'supplier_added',
            'supplier_id' => $supplier->id,
        ]);
        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'pricing']);
    }

    public function test_assign_suppliers_is_idempotent(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplierA = $this->makeSupplier('تأمین‌کننده الف');
        $supplierB = $this->makeSupplier('تأمین‌کننده ب');
        $inquiry = $this->makeInquiry($product, [$supplierA->id]);

        $this->postJson("/admin/inquiries/{$inquiry->id}/suppliers", [
            'supplier_ids' => [$supplierA->id, $supplierB->id],
        ])->assertOk()
            ->assertJsonPath('data.status', 'pricing')
            ->assertJsonCount(2, 'data.inquiry_suppliers');

        $this->postJson("/admin/inquiries/{$inquiry->id}/suppliers", [
            'supplier_ids' => [$supplierA->id, $supplierB->id],
        ])->assertOk()
            ->assertJsonCount(2, 'data.inquiry_suppliers');

        $this->assertDatabaseHas('product_supplier', ['product_id' => $product->id, 'supplier_id' => $supplierA->id]);
        $this->assertDatabaseHas('product_supplier', ['product_id' => $product->id, 'supplier_id' => $supplierB->id]);
    }

    public function test_assign_suppliers_rejects_unapproved_suppliers(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $pending = $this->makeSupplier('تأمین‌کننده در انتظار', 'pending_approval');
        $inquiry = $this->makeInquiry($product);

        $this->postJson("/admin/inquiries/{$inquiry->id}/suppliers", [
            'supplier_ids' => [$pending->id],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['supplier_ids']);
    }

    public function test_save_pricing_resolves_single_supplier_and_moves_to_review(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 150000))
            ->assertOk()
            ->assertJsonPath('data.inquiry_supplier.supplier_id', $supplier->id)
            ->assertJsonPath('data.inquiry_supplier.status', 'pricing_submitted')
            ->assertJsonPath('data.inquiry_supplier.pricing.offered_price', 150000)
            ->assertJsonPath('data.quote.offered_price', 150000)
            ->assertJsonPath('data.inquiry.status', 'review');

        $this->assertDatabaseHas('supplier_quotes', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'offered_price' => 150000,
            'can_supply' => true,
        ]);

        $quote = SupplierQuote::where('product_id', $product->id)->firstOrFail();

        $this->assertDatabaseHas('supplier_quote_lead_times', [
            'supplier_quote_id' => $quote->id,
            'max_quantity' => 100,
            'normal_days' => 7,
            'vip_days' => 3,
        ]);

        $this->assertDatabaseHas('inquiries', [
            'id' => $inquiry->id,
            'status' => 'review',
        ]);
    }

    public function test_save_pricing_can_supply_false_requires_reason(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), [
            'can_supply' => false,
            'not_suppliable_reason' => 'ظرفیت تولید کافی نیست',
        ])->assertOk();

        $this->assertDatabaseHas('supplier_quotes', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'can_supply' => false,
            'not_suppliable_reason' => 'ظرفیت تولید کافی نیست',
        ]);
    }

    public function test_save_pricing_can_supply_false_accepts_empty_supply_fields(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), [
            'can_supply' => false,
            'offered_price' => null,
            'unit_of_measure_id' => $uom->id,
            'lead_time_ranges' => [],
            'price_ttl' => null,
            'notes' => null,
            'not_suppliable_reason' => 'نشد که بشه',
        ])->assertOk();

        $this->assertDatabaseHas('supplier_quotes', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'can_supply' => false,
            'offered_price' => null,
            'unit_of_measure_id' => null,
            'price_ttl' => null,
            'not_suppliable_reason' => 'نشد که بشه',
        ]);
    }

    public function test_finalize_pricing_requires_a_quote(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        // No quote yet -> finalize rejected
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom))->assertOk();

        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")
            ->assertOk()
            ->assertJsonPath('data.status', 'review');
    }

    public function test_approve_requires_a_submitted_quote(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        // No quote -> rejected
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", [
            'supplier_id' => $supplier->id,
        ])->assertStatus(422)->assertJsonValidationErrors('status');

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();

        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", [
            'supplier_id' => $supplier->id,
        ])->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.inquiry_suppliers.0.status', 'approved');
    }

    public function test_can_switch_chosen_supplier_while_approved(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplierA = $this->makeSupplier('تأمین‌کننده الف');
        $supplierB = $this->makeSupplier('تأمین‌کننده ب');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplierA->id, $supplierB->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplierA), $this->pricingPayload($uom))->assertOk();
        $this->putJson($this->pricingUrl($inquiry, $supplierB), $this->pricingPayload($uom, 120000))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplierA->id])->assertOk();

        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplierA->id,
            'is_primary' => true,
        ]);

        // The final supplier can be switched at any time, even while approved.
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplierB->id])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplierB->id,
            'is_primary' => true,
        ]);
        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplierA->id,
            'is_primary' => false,
        ]);
    }

    public function test_reject_all_then_reapply_pricing(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $reason = RejectionReason::create(['context' => 'inquiry', 'title' => 'قیمت بالاست']);
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();

        $this->postJson("/admin/inquiries/{$inquiry->id}/reject-all", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'بازنگری شود',
        ])->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->assertDatabaseHas('inquiries', [
            'id' => $inquiry->id,
            'status' => 'rejected',
            'rejection_reason_id' => $reason->id,
            'rejection_reason_title' => 'قیمت بالاست',
            'rejection_notes' => 'بازنگری شود',
        ]);

        // Rejection is inquiry-scoped but mirrored onto each supplier entry.
        $this->getJson("/admin/inquiries/{$inquiry->id}")
            ->assertOk()
            ->assertJsonPath('data.rejection_reason_title', 'قیمت بالاست')
            ->assertJsonPath('data.rejection_notes', 'بازنگری شود')
            ->assertJsonPath('data.inquiry_suppliers.0.rejection_reason_title', 'قیمت بالاست')
            ->assertJsonPath('data.inquiry_suppliers.0.rejection_notes', 'بازنگری شود');

        // Re-apply: save pricing again + finalize -> review
        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 90000))->assertOk();

        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")
            ->assertOk()
            ->assertJsonPath('data.status', 'review');
    }

    public function test_reject_all_clears_chosen_supplier_when_approved(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $reason = RejectionReason::create(['context' => 'inquiry', 'title' => 'قیمت بالاست']);
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplier->id])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'is_primary' => true,
        ]);

        $this->postJson("/admin/inquiries/{$inquiry->id}/reject-all", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'تأمین‌کننده انتخاب‌شده رد شد',
        ])->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->assertDatabaseHas('inquiries', [
            'id' => $inquiry->id,
            'status' => 'rejected',
            'rejection_reason_id' => $reason->id,
        ]);

        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'is_primary' => false,
        ]);
    }

    public function test_inquiry_show_includes_product_identity_card(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $this->attachSupplier($product, $supplier, true);
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->getJson("/admin/inquiries/{$inquiry->id}")
            ->assertOk()
            ->assertJsonPath('data.request_code', $inquiry->request_code)
            ->assertJsonPath('data.checklist.total', 3)
            ->assertJsonPath('data.checklist.done', 1)
            ->assertJsonPath('data.checklist.steps.0.key', 'assign_suppliers')
            ->assertJsonPath('data.checklist.steps.0.status', 'done')
            ->assertJsonPath('data.checklist.steps.1.status', 'current')
            ->assertJsonPath('data.checklist.steps.2.status', 'pending')
            ->assertJsonStructure([
                'data' => [
                    'product' => [
                        'id',
                        'name',
                        'category_path',
                        'brand',
                        'variations',
                        'metadata',
                        'unit_of_measure',
                        'suppliers',
                        'featured_image',
                        'length',
                        'width',
                        'height',
                        'short_description',
                        'long_description',
                    ],
                    'inquiry_suppliers' => [
                        ['id', 'status', 'rating', 'assigned_admin', 'pricing'],
                    ],
                ],
            ]);
    }

    public function test_inquiry_request_code_uses_short_p_format(): void
    {
        $codes = collect(range(1, 20))->map(fn () => Inquiry::generateRequestCode());

        $codes->each(fn (string $code) => $this->assertMatchesRegularExpression('/^p-[0-9]{5}$/', $code));
        $this->assertCount(20, $codes->unique());
    }

    public function test_price_ttl_is_stored_as_date_and_returned_jalali(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom))
            ->assertOk()
            ->assertJsonPath('data.quote.price_ttl', '1405/06/15');

        $stored = SupplierQuote::where('product_id', $product->id)->firstOrFail();
        $this->assertNotNull($stored->price_ttl);
        $this->assertSame('1405/06/15', JalaliDate::toJalali($stored->price_ttl, 'Y/m/d'));
    }

    public function test_modifying_picked_supplier_price_regresses_to_pending_and_updates_single_quote(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplier->id])->assertOk();

        // Editing the picked supplier's price reopens step 3 (pending) and the
        // single quote row is overwritten (no history).
        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 95000))->assertOk();

        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'pending']);
        $this->assertSame(1, SupplierQuote::where('product_id', $product->id)->count());
        $this->assertDatabaseHas('supplier_quotes', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'offered_price' => 95000,
        ]);
    }

    public function test_modifying_non_picked_supplier_keeps_chosen_supplier(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplierA = $this->makeSupplier('تأمین‌کننده الف');
        $supplierB = $this->makeSupplier('تأمین‌کننده ب');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplierA->id, $supplierB->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplierA), $this->pricingPayload($uom))->assertOk();
        $this->putJson($this->pricingUrl($inquiry, $supplierB), $this->pricingPayload($uom, 120000))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplierA->id])->assertOk();

        // Changing a non-picked supplier must not reopen the approval and the
        // chosen supplier stays selected.
        $this->putJson($this->pricingUrl($inquiry, $supplierB), $this->pricingPayload($uom, 130000))->assertOk();

        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'approved']);
        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplierA->id,
            'is_primary' => true,
        ]);
        $this->assertDatabaseHas('supplier_quotes', [
            'product_id' => $product->id,
            'supplier_id' => $supplierB->id,
            'offered_price' => 130000,
        ]);
    }

    public function test_saving_unchanged_picked_supplier_quote_keeps_approval(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplier->id])->assertOk();

        // Re-saving the same quote for the picked supplier must not reopen approval.
        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom))->assertOk();

        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'approved']);
        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'is_primary' => true,
        ]);
    }

    public function test_lead_time_only_change_keeps_approval_but_flags_sale_review(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplier->id])->assertOk();

        $payload = $this->pricingPayload($uom);
        $payload['lead_time_ranges'] = [
            ['max_quantity' => 100, 'normal_days' => 9, 'vip_days' => 4],
        ];

        $this->putJson($this->pricingUrl($inquiry, $supplier), $payload)->assertOk();

        $this->assertDatabaseHas('inquiries', [
            'id' => $inquiry->id,
            'status' => 'approved',
            'need_sale_review' => true,
        ]);
        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'is_primary' => true,
        ]);
    }

    public function test_attaching_supplier_then_quoting_it_keeps_chosen_supplier(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = Product::create([
            'name' => 'ماگ سرامیکی',
            'slug' => 'ceramic-mug-parent-'.Str::random(4),
        ]);
        $product = Product::create([
            'name' => 'ماگ سرامیکی - مشکی',
            'slug' => 'ceramic-mug-'.Str::random(4),
            'parent_id' => $parent->id,
        ]);

        $supplierA = $this->makeSupplier('تأمین‌کننده الف');
        $supplierB = $this->makeSupplier('تأمین‌کننده ب');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplierA->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplierA), $this->pricingPayload($uom))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplierA->id])->assertOk();

        // Connect supplier B to the product from the supplier profile.
        $this->postJson("/admin/suppliers/{$supplierB->id}/goods", [
            'goods_ids' => [$product->id],
        ])->assertOk();

        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'approved']);
        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplierA->id,
            'is_primary' => true,
        ]);

        // Add a quote for the newly connected supplier.
        $this->putJson($this->pricingUrl($inquiry, $supplierB), $this->pricingPayload($uom, 120000))->assertOk();

        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'approved']);
        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplierA->id,
            'is_primary' => true,
        ]);
    }

    public function test_unanswered_supplier_does_not_block_chosen_supplier(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplierA = $this->makeSupplier('تأمین‌کننده الف');
        $supplierB = $this->makeSupplier('تأمین‌کننده ب');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplierA->id, $supplierB->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplierA), $this->pricingPayload($uom))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplierA->id])->assertOk();

        // Re-saving the chosen supplier's quote while B has not answered keeps
        // the inquiry approved and A as the chosen supplier.
        $this->putJson($this->pricingUrl($inquiry, $supplierA), $this->pricingPayload($uom))->assertOk();

        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'approved']);
        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplierA->id,
            'is_primary' => true,
        ]);

        // B can stay unanswered; adding its quote later changes nothing.
        $this->putJson($this->pricingUrl($inquiry, $supplierB), $this->pricingPayload($uom, 120000))->assertOk();

        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'approved']);
        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplierA->id,
            'is_primary' => true,
        ]);
    }

    public function test_removing_picked_supplier_regresses_inquiry(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplierA = $this->makeSupplier('تأمین‌کننده الف');
        $supplierB = $this->makeSupplier('تأمین‌کننده ب');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplierA->id, $supplierB->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplierA), $this->pricingPayload($uom))->assertOk();
        $this->putJson($this->pricingUrl($inquiry, $supplierB), $this->pricingPayload($uom, 120000))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplierA->id])->assertOk();

        // Remove the picked supplier -> approval invalidated -> pending
        $this->postJson("/admin/inquiries/{$inquiry->id}/suppliers", [
            'supplier_ids' => [$supplierB->id],
        ])->assertOk()
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseMissing('product_supplier', ['product_id' => $product->id, 'supplier_id' => $supplierA->id]);
    }

    public function test_adding_supplier_keeps_chosen_supplier_approved(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplierA = $this->makeSupplier('تأمین‌کننده الف');
        $supplierB = $this->makeSupplier('تأمین‌کننده ب');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplierA->id]);

        // Choose supplier A.
        $this->putJson($this->pricingUrl($inquiry, $supplierA), $this->pricingPayload($uom))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", ['supplier_id' => $supplierA->id])->assertOk();

        // Adding a new supplier must not require choosing again.
        $this->postJson("/admin/inquiries/{$inquiry->id}/suppliers", [
            'supplier_ids' => [$supplierA->id, $supplierB->id],
        ])->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonCount(2, 'data.inquiry_suppliers');

        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplierA->id,
            'is_primary' => true,
        ]);
        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplierB->id,
            'is_primary' => false,
        ]);
    }

    public function test_assign_suppliers_allowed_after_pricing_started(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplierA = $this->makeSupplier('تأمین‌کننده الف');
        $supplierB = $this->makeSupplier('تأمین‌کننده ب');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplierA->id]);

        // Move to review (single supplier priced)
        $this->putJson($this->pricingUrl($inquiry, $supplierA), $this->pricingPayload($uom))->assertOk();

        // No supplier chosen yet: adding another supplier moves to pricing.
        $this->postJson("/admin/inquiries/{$inquiry->id}/suppliers", [
            'supplier_ids' => [$supplierA->id, $supplierB->id],
        ])->assertOk()
            ->assertJsonPath('data.status', 'pricing')
            ->assertJsonCount(2, 'data.inquiry_suppliers');
    }

    public function test_assign_suppliers_records_supplier_added_activity(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده جدید');
        $inquiry = $this->makeInquiry($product);

        $this->postJson("/admin/inquiries/{$inquiry->id}/suppliers", [
            'supplier_ids' => [$supplier->id],
        ])->assertOk()
            ->assertJsonPath('data.last_activity.code', 'supplier_added')
            ->assertJsonPath('data.last_activity.message', 'تامین کننده جدید');

        $this->assertDatabaseHas('inquiry_activities', [
            'inquiry_id' => $inquiry->id,
            'type' => 'supplier_added',
            'supplier_id' => $supplier->id,
        ]);
    }

    public function test_save_pricing_records_new_and_updated_quote_activities(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 150000))
            ->assertOk()
            ->assertJsonPath('data.inquiry.last_activity.code', 'quote_submitted')
            ->assertJsonPath('data.inquiry.last_activity.message', 'پاسخ جدید');

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 160000))
            ->assertOk()
            ->assertJsonPath('data.inquiry.last_activity.code', 'quote_updated')
            ->assertJsonPath('data.inquiry.last_activity.message', 'تغییر پاسخ');

        $this->assertDatabaseHas('inquiry_activities', [
            'inquiry_id' => $inquiry->id,
            'type' => 'quote_submitted',
            'supplier_id' => $supplier->id,
        ]);
        $this->assertDatabaseHas('inquiry_activities', [
            'inquiry_id' => $inquiry->id,
            'type' => 'quote_updated',
            'supplier_id' => $supplier->id,
        ]);
    }

    public function test_inquiry_list_and_detail_expose_last_activity(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom))->assertOk();

        $this->getJson('/admin/inquiries')
            ->assertOk()
            ->assertJsonPath('data.0.last_activity.code', 'quote_submitted')
            ->assertJsonPath('data.0.last_activity.message', 'پاسخ جدید');

        $this->getJson("/admin/inquiries/{$inquiry->id}")
            ->assertOk()
            ->assertJsonPath('data.last_activity.code', 'quote_submitted')
            ->assertJsonPath('data.last_activity.message', 'پاسخ جدید');
    }

    public function test_save_pricing_records_full_quote_history(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 150000))->assertOk();

        $this->assertDatabaseHas('supplier_quote_histories', [
            'inquiry_id' => $inquiry->id,
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'can_supply' => true,
            'offered_price' => 150000,
            'unit_of_measure_id' => $uom->id,
        ]);

        $history = SupplierQuoteHistory::where('inquiry_id', $inquiry->id)->firstOrFail();

        $this->assertSame(100, $history->lead_time_ranges[0]['max_quantity']);
        $this->assertSame(7, $history->lead_time_ranges[0]['normal_days']);
        $this->assertSame(3, $history->lead_time_ranges[0]['vip_days']);
    }

    public function test_inquiry_supplier_pricing_exposes_previous_price(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 150000))->assertOk();

        $this->getJson("/admin/inquiries/{$inquiry->id}")
            ->assertOk()
            ->assertJsonPath('data.inquiry_suppliers.0.pricing.previous_price', null);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 160000))->assertOk();

        $this->getJson("/admin/inquiries/{$inquiry->id}")
            ->assertOk()
            ->assertJsonPath('data.inquiry_suppliers.0.pricing.offered_price', 160000)
            ->assertJsonPath('data.inquiry_suppliers.0.pricing.previous_price', 150000);
    }

    public function test_supplier_product_quote_history_route(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);

        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 150000))->assertOk();
        $this->putJson($this->pricingUrl($inquiry, $supplier), $this->pricingPayload($uom, 160000))->assertOk();

        $this->getJson("/admin/suppliers/{$supplier->id}/products/{$product->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.offered_price', 160000)
            ->assertJsonPath('data.1.offered_price', 150000)
            ->assertJsonPath('meta.supplier.id', $supplier->id)
            ->assertJsonPath('meta.product.id', $product->id);
    }

    public function test_cancel_inquiry_stores_optional_cancellation_notes(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();

        $withNotes = $this->makeInquiry($product);
        $this->postJson("/admin/inquiries/{$withNotes->id}/cancel", [
            'cancellation_notes' => '  customer changed mind  ',
        ])->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation_notes', 'customer changed mind');

        $this->assertSame('customer changed mind', $withNotes->fresh()->cancellation_notes);

        $withoutNotes = $this->makeInquiry($product);
        $this->postJson("/admin/inquiries/{$withoutNotes->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation_notes', null);

        $blank = $this->makeInquiry($product);
        $this->postJson("/admin/inquiries/{$blank->id}/cancel", [
            'cancellation_notes' => '   ',
        ])->assertStatus(422)->assertJsonValidationErrors('cancellation_notes');

        $this->assertNotSame('cancelled', $blank->fresh()->status);
    }
}
