<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Inquiry;
use App\Models\InquirySupplier;
use App\Models\Product;
use App\Models\RejectionReason;
use App\Models\Supplier;
use App\Models\UnitOfMeasure;
use App\Support\JalaliDate;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InquiryFlowTest extends TestCase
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

    protected function makeSupplier(string $name, string $status = 'approved'): Supplier
    {
        return Supplier::create([
            'name' => $name,
            'status' => $status,
            'is_active' => true,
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
            'is_manual' => true,
            'request_code' => Inquiry::generateRequestCode(),
            'status' => 'supplier_assignment',
            'expires_at' => now()->addHours(24),
        ]);

        foreach ($supplierIds as $supplierId) {
            InquirySupplier::create([
                'inquiry_id' => $inquiry->id,
                'supplier_id' => $supplierId,
                'status' => 'assigned',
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
            ->assertJsonStructure(['data' => [['id', 'name', 'rating', 'specialist']]]);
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
            ->assertJsonPath('inquiry.status', 'supplier_assignment')
            ->assertJsonCount(2, 'inquiry.inquiry_suppliers');

        $this->postJson("/admin/inquiries/{$inquiry->id}/suppliers", [
            'supplier_ids' => [$supplierA->id, $supplierB->id],
        ])->assertOk()
            ->assertJsonCount(2, 'inquiry.inquiry_suppliers');
    }

    public function test_assign_suppliers_rejects_unapproved_suppliers(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $pending = $this->makeSupplier('تأمین‌کننده در انتظار', 'pending_approval');
        $inquiry = $this->makeInquiry($product);

        $this->postJson("/admin/inquiries/{$inquiry->id}/suppliers", [
            'supplier_ids' => [$pending->id],
        ])->assertStatus(500);
    }

    public function test_save_pricing_moves_inquiry_to_pricing(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);
        $inquirySupplier = $inquiry->inquirySuppliers()->first();

        $this->putJson("/admin/inquiry-suppliers/{$inquirySupplier->id}/pricing", $this->pricingPayload($uom, 150000))
            ->assertOk();

        $this->assertDatabaseHas('inquiry_suppliers', [
            'id' => $inquirySupplier->id,
            'status' => 'pricing_submitted',
            'offered_price' => 150000,
            'can_supply' => true,
        ]);

        $this->assertDatabaseHas('lead_times', [
            'inquiry_supplier_id' => $inquirySupplier->id,
            'max_quantity' => 100,
            'normal_days' => 7,
            'vip_days' => 3,
        ]);

        $this->assertDatabaseHas('inquiries', [
            'id' => $inquiry->id,
            'status' => 'pricing',
        ]);
    }

    public function test_save_pricing_can_supply_false_requires_reason(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $inquiry = $this->makeInquiry($product, [$supplier->id]);
        $inquirySupplier = $inquiry->inquirySuppliers()->first();

        $this->putJson("/admin/inquiry-suppliers/{$inquirySupplier->id}/pricing", [
            'can_supply' => false,
            'not_suppliable_reason' => 'ظرفیت تولید کافی نیست',
        ])->assertOk();

        $this->assertDatabaseHas('inquiry_suppliers', [
            'id' => $inquirySupplier->id,
            'status' => 'pricing_submitted',
            'can_supply' => false,
            'not_suppliable_reason' => 'ظرفیت تولید کافی نیست',
        ]);
    }

    public function test_finalize_pricing_requires_every_supplier_submitted(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplierA = $this->makeSupplier('تأمین‌کننده الف');
        $supplierB = $this->makeSupplier('تأمین‌کننده ب');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplierA->id, $supplierB->id]);

        $first = $inquiry->inquirySuppliers()->where('supplier_id', $supplierA->id)->first();
        $this->putJson("/admin/inquiry-suppliers/{$first->id}/pricing", $this->pricingPayload($uom))->assertOk();

        // Second supplier not submitted -> finalize rejected
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertStatus(500);

        $second = $inquiry->inquirySuppliers()->where('supplier_id', $supplierB->id)->first();
        $this->putJson("/admin/inquiry-suppliers/{$second->id}/pricing", $this->pricingPayload($uom, 120000))->assertOk();

        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")
            ->assertOk()
            ->assertJsonPath('inquiry.status', 'review');
    }

    public function test_approve_requires_review_status(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);
        $inquirySupplier = $inquiry->inquirySuppliers()->first();

        // Not in review -> rejected
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", [
            'inquiry_supplier_id' => $inquirySupplier->id,
        ])->assertStatus(500);

        $this->putJson("/admin/inquiry-suppliers/{$inquirySupplier->id}/pricing", $this->pricingPayload($uom))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();

        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", [
            'inquiry_supplier_id' => $inquirySupplier->id,
        ])->assertOk()
            ->assertJsonPath('inquiry.status', 'approved')
            ->assertJsonPath('inquiry.inquiry_suppliers.0.status', 'approved');
    }

    public function test_reject_all_then_reapply_pricing(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $reason = RejectionReason::create(['context' => 'inquiry', 'title' => 'قیمت بالاست']);
        $inquiry = $this->makeInquiry($product, [$supplier->id]);
        $inquirySupplier = $inquiry->inquirySuppliers()->first();

        $this->putJson("/admin/inquiry-suppliers/{$inquirySupplier->id}/pricing", $this->pricingPayload($uom))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();

        $this->postJson("/admin/inquiries/{$inquiry->id}/reject-all", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'بازنگری شود',
        ])->assertOk()
            ->assertJsonPath('inquiry.status', 'rejected');

        $this->assertDatabaseHas('inquiry_suppliers', [
            'id' => $inquirySupplier->id,
            'status' => 'rejected',
            'rejection_reason_id' => $reason->id,
            'rejection_reason_title' => 'قیمت بالاست',
            'rejection_notes' => 'بازنگری شود',
        ]);

        // Re-apply: save pricing again + finalize -> review
        $this->putJson("/admin/inquiry-suppliers/{$inquirySupplier->id}/pricing", $this->pricingPayload($uom, 90000))->assertOk();

        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")
            ->assertOk()
            ->assertJsonPath('inquiry.status', 'review');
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
                        ['id', 'status', 'rating', 'specialist', 'pricing', 'rejection_reason_id'],
                    ],
                ],
            ]);
    }

    protected function approveInquiry(Inquiry $inquiry, InquirySupplier $inquirySupplier, UnitOfMeasure $uom): void
    {
        $this->putJson("/admin/inquiry-suppliers/{$inquirySupplier->id}/pricing", $this->pricingPayload($uom))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", [
            'inquiry_supplier_id' => $inquirySupplier->id,
        ])->assertOk();
    }

    public function test_price_ttl_is_stored_as_date_and_returned_jalali(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);
        $inquirySupplier = $inquiry->inquirySuppliers()->first();

        $this->putJson("/admin/inquiry-suppliers/{$inquirySupplier->id}/pricing", $this->pricingPayload($uom))
            ->assertOk()
            ->assertJsonPath('inquiry_supplier.pricing.price_ttl', '1405/06/15');

        $stored = InquirySupplier::findOrFail($inquirySupplier->id);
        $this->assertNotNull($stored->price_ttl);
        $this->assertSame('1405/06/15', JalaliDate::toJalali($stored->price_ttl, 'Y/m/d'));
    }

    public function test_modifying_picked_supplier_price_regresses_to_pricing(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplier = $this->makeSupplier('تأمین‌کننده');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplier->id]);
        $inquirySupplier = $inquiry->inquirySuppliers()->first();

        $this->approveInquiry($inquiry, $inquirySupplier, $uom);

        // Modify the picked supplier's price -> approval invalidated -> need price
        $this->putJson("/admin/inquiry-suppliers/{$inquirySupplier->id}/pricing", $this->pricingPayload($uom, 95000))
            ->assertOk();

        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'pricing']);
        $this->assertDatabaseHas('inquiry_suppliers', ['id' => $inquirySupplier->id, 'status' => 'pricing_submitted']);
    }

    public function test_modifying_non_picked_supplier_keeps_approved(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplierA = $this->makeSupplier('تأمین‌کننده الف');
        $supplierB = $this->makeSupplier('تأمین‌کننده ب');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplierA->id, $supplierB->id]);

        $picked = $inquiry->inquirySuppliers()->where('supplier_id', $supplierA->id)->first();
        $other = $inquiry->inquirySuppliers()->where('supplier_id', $supplierB->id)->first();

        $this->putJson("/admin/inquiry-suppliers/{$picked->id}/pricing", $this->pricingPayload($uom))->assertOk();
        $this->putJson("/admin/inquiry-suppliers/{$other->id}/pricing", $this->pricingPayload($uom, 120000))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", [
            'inquiry_supplier_id' => $picked->id,
        ])->assertOk();

        // Changing the non-picked supplier's price does not affect the approval
        $this->putJson("/admin/inquiry-suppliers/{$other->id}/pricing", $this->pricingPayload($uom, 130000))->assertOk();

        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'approved']);
        $this->assertDatabaseHas('inquiry_suppliers', ['id' => $picked->id, 'status' => 'approved']);
    }

    public function test_removing_picked_supplier_regresses_inquiry(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplierA = $this->makeSupplier('تأمین‌کننده الف');
        $supplierB = $this->makeSupplier('تأمین‌کننده ب');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplierA->id, $supplierB->id]);

        $picked = $inquiry->inquirySuppliers()->where('supplier_id', $supplierA->id)->first();
        $other = $inquiry->inquirySuppliers()->where('supplier_id', $supplierB->id)->first();

        $this->putJson("/admin/inquiry-suppliers/{$picked->id}/pricing", $this->pricingPayload($uom))->assertOk();
        $this->putJson("/admin/inquiry-suppliers/{$other->id}/pricing", $this->pricingPayload($uom, 120000))->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/finalize-pricing")->assertOk();
        $this->postJson("/admin/inquiries/{$inquiry->id}/approve", [
            'inquiry_supplier_id' => $picked->id,
        ])->assertOk();

        // Remove the picked supplier -> remaining supplier is priced -> review
        $this->postJson("/admin/inquiries/{$inquiry->id}/suppliers", [
            'supplier_ids' => [$supplierB->id],
        ])->assertOk()
            ->assertJsonPath('inquiry.status', 'review');

        $this->assertDatabaseMissing('inquiry_suppliers', ['inquiry_id' => $inquiry->id, 'supplier_id' => $supplierA->id]);
    }

    public function test_assign_suppliers_allowed_after_pricing_started(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct();
        $supplierA = $this->makeSupplier('تأمین‌کننده الف');
        $supplierB = $this->makeSupplier('تأمین‌کننده ب');
        $uom = $this->makeUom();
        $inquiry = $this->makeInquiry($product, [$supplierA->id]);
        $inquirySupplier = $inquiry->inquirySuppliers()->first();

        // Move to pricing
        $this->putJson("/admin/inquiry-suppliers/{$inquirySupplier->id}/pricing", $this->pricingPayload($uom))->assertOk();

        // Adding another supplier while in pricing is allowed
        $this->postJson("/admin/inquiries/{$inquiry->id}/suppliers", [
            'supplier_ids' => [$supplierA->id, $supplierB->id],
        ])->assertOk()
            ->assertJsonPath('inquiry.status', 'pricing')
            ->assertJsonCount(2, 'inquiry.inquiry_suppliers');
    }
}
