<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Inquiry;
use App\Models\InvoiceItemComponent;
use App\Models\PriceInquiryQuote;
use App\Models\PriceInquiryRequest;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\UnitOfMeasure;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SupplyRolesTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(array $permissions, ?string $email = null): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Supply',
            'last_name' => Str::random(4),
            'email' => $email ?? 'supply'.Str::random(6).'@example.com',
            'password' => bcrypt('password'),
        ]);

        foreach ($permissions as $permission) {
            $admin->givePermissionTo(Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'admin-api',
            ]));
        }

        return $admin;
    }

    protected function makeSuperAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'super'.Str::random(6).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeSupplier(string $name, bool $printed = false, ?int $assignedAdminId = null): Supplier
    {
        return Supplier::create([
            'name' => $name,
            'status' => 'approved',
            'is_active' => true,
            'is_profile_completed' => true,
            'is_printed_only' => $printed,
            'assigned_admin_id' => $assignedAdminId,
        ]);
    }

    protected function makeProduct(string $name, string $type = 'general'): Product
    {
        $parent = Product::create([
            'name' => $name,
            'slug' => Str::slug($name).'-parent-'.Str::random(4),
            'product_type' => $type,
        ]);

        return Product::create([
            'name' => 'Variation',
            'slug' => Str::slug($name).'-variation-'.Str::random(4),
            'parent_id' => $parent->id,
            'product_type' => $type,
        ]);
    }

    protected function makeInquiry(Product $product, array $suppliers): Inquiry
    {
        $inquiry = Inquiry::create([
            'product_id' => $product->id,
            'request_code' => Inquiry::generateRequestCode(),
            'status' => 'supplier_assignment',
        ]);

        foreach ($suppliers as $supplier) {
            $product->suppliers()->syncWithoutDetaching([
                $supplier->id => ['is_primary' => false, 'inquiries_enabled' => true],
            ]);
        }

        return $inquiry;
    }

    protected function makeSupplyOrder(Supplier $supplier, Product $product): SupplyOrder
    {
        $warehouse = Warehouse::firstOrCreate(
            ['is_main' => true],
            ['name' => 'Main'],
        );

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => 'ordered',
            'ordered_at' => now(),
        ]);

        $component = InvoiceItemComponent::create([
            'product_id' => $product->id,
            'supply_order_id' => $order->id,
            'quantity' => 1,
            'ordered_quantity' => 1,
        ]);

        $order->update(['invoice_item_component_id' => $component->id]);

        return $order->fresh();
    }

    protected function makeUom(): UnitOfMeasure
    {
        return UnitOfMeasure::create(['name' => 'Count', 'symbol' => 'تعداد']);
    }

    protected function makePriceInquiry(Product $product, array $suppliers = []): PriceInquiryRequest
    {
        $request = PriceInquiryRequest::create([
            'product_id' => $product->id,
            'quantity' => 100,
            'description' => 'Test price inquiry',
            'status' => 'pending',
            'expires_at' => now()->addHours(24),
        ]);

        foreach ($suppliers as $supplier) {
            $product->suppliers()->syncWithoutDetaching([
                $supplier->id => ['is_primary' => false, 'inquiries_enabled' => false],
            ]);

            PriceInquiryQuote::create([
                'price_inquiry_request_id' => $request->id,
                'supplier_id' => $supplier->id,
            ]);
        }

        return $request;
    }

    public function test_supplier_visibility_and_officer_edit_scope(): void
    {
        $manager = $this->makeAdmin(['supply.manager']);
        $printedManager = $this->makeAdmin(['supply.printed-manager']);
        $officer = $this->makeAdmin(['supply.officer']);
        $printedOfficer = $this->makeAdmin(['supply.printed-officer']);

        $normal = $this->makeSupplier('Normal', false, $officer->id);
        $printed = $this->makeSupplier('Printed', true, $printedOfficer->id);
        $this->makeSupplier('Unassigned', false, null);

        $this->actingAs($manager, 'admin-api');
        $this->getJson('/admin/suppliers')->assertOk()->assertJsonCount(3, 'data');

        $this->actingAs($printedManager, 'admin-api');
        $this->getJson('/admin/suppliers')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $printed->id);

        $this->actingAs($officer, 'admin-api');
        $this->getJson('/admin/suppliers')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $normal->id);

        $this->actingAs($printedOfficer, 'admin-api');
        $this->getJson('/admin/suppliers')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $printed->id);

        $this->actingAs($officer, 'admin-api');
        $this->putJson("/admin/suppliers/{$normal->id}", [
            'name' => 'Normal Updated',
            'assigned_admin_id' => $officer->id,
        ])->assertOk();

        $this->putJson("/admin/suppliers/{$printed->id}", [
            'name' => 'Should Fail',
            'assigned_admin_id' => $printedOfficer->id,
        ])->assertForbidden();
    }

    public function test_officer_create_supplier_auto_assigns_self(): void
    {
        $officer = $this->makeAdmin(['supply.officer']);
        $other = $this->makeAdmin(['supply.officer']);
        $printedOfficer = $this->makeAdmin(['supply.printed-officer']);

        $this->actingAs($officer, 'admin-api');

        $this->postJson('/admin/suppliers', [
            'nature' => 'legal',
            'legal_name' => 'شرکت نمونه',
            'contact_name' => 'علی رضایی',
            'head_office_address' => 'تهران، خیابان نمونه',
            'contact_mobile' => '09120000000',
            'assigned_admin_id' => $other->id,
        ])->assertCreated()
            ->assertJsonPath('data.assigned_admin_id', $officer->id);

        $this->actingAs($printedOfficer, 'admin-api');

        $this->postJson('/admin/suppliers', [
            'nature' => 'legal',
            'legal_name' => 'شرکت چاپی',
            'contact_name' => 'علی رضایی',
            'head_office_address' => 'تهران، خیابان نمونه',
            'contact_mobile' => '09120000000',
            'is_printed_only' => true,
        ])->assertCreated()
            ->assertJsonPath('data.assigned_admin_id', $printedOfficer->id);
    }

    public function test_officer_completion_auto_assigns_self_without_admin_field(): void
    {
        $officer = $this->makeAdmin(['supply.officer']);
        $other = $this->makeAdmin(['supply.officer']);
        $supplier = $this->makeSupplier('Normal', false, $officer->id);

        $this->actingAs($officer, 'admin-api');

        $this->putJson("/admin/suppliers/{$supplier->id}", [
            'mode' => 'completion',
            'assigned_admin_id' => $other->id,
            'supplier_sepidar_code' => 'SEP-0001',
            'economic_code' => '222222222',
            'landline' => '021-12345678',
            'warehouse_address' => 'تهران، شهرک صنعتی نمونه',
            'financial_manager_name' => 'رضا کریمی',
            'financial_manager_mobile' => '09120000001',
        ])->assertOk()
            ->assertJsonPath('data.assigned_admin_id', $officer->id);

        $this->assertSame($officer->id, $supplier->fresh()->assigned_admin_id);
    }

    public function test_inquiry_stage_permissions_and_officer_supplier_filtering(): void
    {
        $manager = $this->makeAdmin(['supply.manager']);
        $officerA = $this->makeAdmin(['supply.officer']);
        $officerB = $this->makeAdmin(['supply.officer']);

        $product = $this->makeProduct('General', 'general');
        $supplierA = $this->makeSupplier('A', false, $officerA->id);
        $supplierB = $this->makeSupplier('B', false, $officerB->id);
        $inquiry = $this->makeInquiry($product, [$supplierA, $supplierB]);
        $uom = $this->makeUom();

        $this->actingAs($officerA, 'admin-api');
        $this->getJson("/admin/inquiries/{$inquiry->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.inquiry_suppliers')
            ->assertJsonPath('data.inquiry_suppliers.0.supplier_id', $supplierA->id)
            ->assertJsonPath('data.checklist.steps.0.can_act', false)
            ->assertJsonPath('data.checklist.steps.1.can_act', true)
            ->assertJsonPath('data.checklist.steps.2.can_act', false);

        $this->postJson("/admin/inquiries/{$inquiry->id}/suppliers", [
            'supplier_ids' => [$supplierA->id],
        ])->assertForbidden();

        $this->putJson("/admin/inquiries/{$inquiry->id}/suppliers/{$supplierB->id}/pricing", [
            'can_supply' => true,
            'offered_price' => 100000,
            'unit_of_measure_id' => $uom->id,
            'lead_time_ranges' => [
                ['max_quantity' => 100, 'normal_days' => 7, 'vip_days' => 3],
            ],
            'price_ttl' => '1405/06/15',
        ])->assertForbidden();

        $this->putJson("/admin/inquiries/{$inquiry->id}/suppliers/{$supplierA->id}/pricing", [
            'can_supply' => true,
            'offered_price' => 100000,
            'unit_of_measure_id' => $uom->id,
            'lead_time_ranges' => [
                ['max_quantity' => 100, 'normal_days' => 7, 'vip_days' => 3],
            ],
            'price_ttl' => '1405/06/15',
        ])->assertOk();

        $this->actingAs($manager, 'admin-api');
        $this->getJson("/admin/inquiries/{$inquiry->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.inquiry_suppliers')
            ->assertJsonPath('data.checklist.steps.0.can_act', true)
            ->assertJsonPath('data.checklist.steps.1.can_act', false)
            ->assertJsonPath('data.checklist.steps.2.can_act', true);

        $this->putJson("/admin/inquiries/{$inquiry->id}/suppliers/{$supplierA->id}/pricing", [
            'can_supply' => true,
            'offered_price' => 100000,
            'unit_of_measure_id' => $uom->id,
            'lead_time_ranges' => [
                ['max_quantity' => 100, 'normal_days' => 7, 'vip_days' => 3],
            ],
            'price_ttl' => '1405/06/15',
        ])->assertForbidden();
    }

    public function test_supplier_approval_is_manager_only_and_requires_assigned_admin(): void
    {
        $manager = $this->makeAdmin(['supply.manager']);
        $printedManager = $this->makeAdmin(['supply.printed-manager']);
        $officer = $this->makeAdmin(['supply.officer']);

        $supplier = Supplier::create([
            'name' => 'Pending',
            'status' => 'pending_approval',
            'is_active' => true,
            'is_profile_completed' => true,
            'is_printed_only' => false,
        ]);

        $printedSupplier = Supplier::create([
            'name' => 'Pending Printed',
            'status' => 'pending_approval',
            'is_active' => true,
            'is_profile_completed' => true,
            'is_printed_only' => true,
        ]);

        $this->actingAs($officer, 'admin-api');
        $this->postJson("/admin/suppliers/{$supplier->id}/approve")->assertForbidden();

        $this->actingAs($manager, 'admin-api');
        $this->getJson('/admin/suppliers?status=pending_approval')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->postJson("/admin/suppliers/{$supplier->id}/approve")
            ->assertStatus(422)
            ->assertJsonValidationErrors('assigned_admin_id');

        $this->postJson("/admin/suppliers/{$supplier->id}/approve", [
            'assigned_admin_id' => $officer->id,
        ])->assertOk();

        $this->assertSame($officer->id, $supplier->fresh()->assigned_admin_id);
        $this->assertTrue($supplier->fresh()->is_approved);

        $this->actingAs($printedManager, 'admin-api');
        $this->getJson('/admin/suppliers?status=pending_approval')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $printedSupplier->id);
    }

    public function test_supply_orders_manager_read_only_and_officer_acts_own(): void
    {
        $manager = $this->makeAdmin(['supply.manager']);
        $officerA = $this->makeAdmin(['supply.officer']);
        $officerB = $this->makeAdmin(['supply.officer']);

        $product = $this->makeProduct('General', 'general');
        $supplierA = $this->makeSupplier('A', false, $officerA->id);
        $supplierB = $this->makeSupplier('B', false, $officerB->id);
        $orderA = $this->makeSupplyOrder($supplierA, $product);
        $orderB = $this->makeSupplyOrder($supplierB, $product);

        $this->actingAs($manager, 'admin-api');
        $this->getJson('/admin/supply-orders')->assertOk()->assertJsonCount(2, 'data');
        $this->putJson("/admin/supply-orders/{$orderA->id}", [])->assertForbidden();

        $this->actingAs($officerA, 'admin-api');
        $this->getJson('/admin/supply-orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $orderA->id);
        $this->getJson("/admin/supply-orders/{$orderB->id}")->assertForbidden();
        $this->putJson("/admin/supply-orders/{$orderA->id}", [])->assertOk();
    }

    public function test_supplier_accounting_visibility(): void
    {
        $manager = $this->makeAdmin(['supply.manager']);
        $printedManager = $this->makeAdmin(['supply.printed-manager']);
        $officerA = $this->makeAdmin(['supply.officer']);
        $officerB = $this->makeAdmin(['supply.officer']);
        $printedOfficer = $this->makeAdmin(['supply.printed-officer']);

        $supplierA = $this->makeSupplier('A', false, $officerA->id);
        $supplierB = $this->makeSupplier('B', false, $officerB->id);
        $printed = $this->makeSupplier('Printed', true, $printedOfficer->id);

        $this->actingAs($manager, 'admin-api');
        $this->getJson('/admin/supplier-accounting')->assertOk()->assertJsonCount(3, 'data');

        $this->actingAs($printedManager, 'admin-api');
        $this->getJson('/admin/supplier-accounting')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.supplier.id', $printed->id);

        $this->actingAs($officerA, 'admin-api');
        $this->getJson('/admin/supplier-accounting')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.supplier.id', $supplierA->id);

        $this->getJson("/admin/supplier-accounting/{$supplierB->id}")->assertForbidden();
        $this->getJson("/admin/supplier-accounting/{$supplierA->id}")->assertOk();
    }

    public function test_permission_catalog_contains_supply_permissions(): void
    {
        $this->actingAs($this->makeSuperAdmin(), 'admin-api');

        $this->getJson('/admin/permissions')
            ->assertOk()
            ->assertJsonFragment(['key' => 'supply'])
            ->assertJsonFragment(['name' => 'supply.officer', 'label' => 'کارشناس تامین'])
            ->assertJsonFragment(['name' => 'supply.printed-officer', 'label' => 'کارشناس چاپ'])
            ->assertJsonFragment(['name' => 'supply.manager', 'label' => 'مدیر تامین'])
            ->assertJsonFragment(['name' => 'supply.printed-manager', 'label' => 'مدیر چاپ']);
    }

    public function test_price_inquiry_supply_role_visibility_and_quote_filtering(): void
    {
        $manager = $this->makeAdmin(['supply.manager']);
        $printedManager = $this->makeAdmin(['supply.printed-manager']);
        $officerA = $this->makeAdmin(['supply.officer']);
        $officerB = $this->makeAdmin(['supply.officer']);
        $printedOfficer = $this->makeAdmin(['supply.printed-officer']);

        $generalProduct = $this->makeProduct('General', 'general');
        $supplierA = $this->makeSupplier('A', false, $officerA->id);
        $supplierB = $this->makeSupplier('B', false, $officerB->id);
        $generalRequest = $this->makePriceInquiry($generalProduct, [$supplierA, $supplierB]);

        $printedProduct = $this->makeProduct('Printed', 'printed');
        $printedSupplier = $this->makeSupplier('Printed Supplier', true, $printedOfficer->id);
        $printedRequest = $this->makePriceInquiry($printedProduct, [$printedSupplier]);

        $this->actingAs($manager, 'admin-api');
        $this->getJson('/admin/supply/price-inquiries')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.can_act', false);

        $this->actingAs($officerA, 'admin-api');
        $this->getJson('/admin/supply/price-inquiries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $generalRequest->id)
            ->assertJsonCount(1, 'data.0.quotes')
            ->assertJsonPath('data.0.quotes.0.supplier_id', $supplierA->id)
            ->assertJsonPath('data.0.can_act', true);

        $this->actingAs($officerB, 'admin-api');
        $this->getJson('/admin/supply/price-inquiries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $generalRequest->id)
            ->assertJsonCount(1, 'data.0.quotes')
            ->assertJsonPath('data.0.quotes.0.supplier_id', $supplierB->id);

        $this->actingAs($printedManager, 'admin-api');
        $this->getJson('/admin/supply/price-inquiries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $printedRequest->id)
            ->assertJsonPath('data.0.can_act', false);

        $this->actingAs($printedOfficer, 'admin-api');
        $this->getJson('/admin/supply/price-inquiries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $printedRequest->id)
            ->assertJsonCount(1, 'data.0.quotes')
            ->assertJsonPath('data.0.quotes.0.supplier_id', $printedSupplier->id)
            ->assertJsonPath('data.0.can_act', true);
    }

    public function test_price_inquiry_show_is_accessible_to_supply_roles_and_sale_viewers(): void
    {
        $manager = $this->makeAdmin(['supply.manager']);
        $printedManager = $this->makeAdmin(['supply.printed-manager']);
        $officerA = $this->makeAdmin(['supply.officer']);
        $officerB = $this->makeAdmin(['supply.officer']);
        $printedOfficer = $this->makeAdmin(['supply.printed-officer']);
        $saleViewer = $this->makeAdmin(['sales.price-inquiries.view']);
        $noAccess = $this->makeAdmin([]);

        $generalProduct = $this->makeProduct('General', 'general');
        $supplierA = $this->makeSupplier('A', false, $officerA->id);
        $supplierB = $this->makeSupplier('B', false, $officerB->id);
        $generalRequest = $this->makePriceInquiry($generalProduct, [$supplierA, $supplierB]);

        $printedProduct = $this->makeProduct('Printed', 'printed');
        $printedSupplier = $this->makeSupplier('Printed Supplier', true, $printedOfficer->id);
        $printedRequest = $this->makePriceInquiry($printedProduct, [$printedSupplier]);

        $this->actingAs($manager, 'admin-api');
        $this->getJson("/admin/sales/price-inquiries/{$generalRequest->id}")
            ->assertOk()
            ->assertJsonPath('data.price_inquiry.id', $generalRequest->id);

        $this->actingAs($printedManager, 'admin-api');
        $this->getJson("/admin/sales/price-inquiries/{$printedRequest->id}")->assertOk();
        $this->getJson("/admin/sales/price-inquiries/{$generalRequest->id}")->assertForbidden();

        $this->actingAs($officerA, 'admin-api');
        $this->getJson("/admin/sales/price-inquiries/{$generalRequest->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.price_inquiry.quotes')
            ->assertJsonPath('data.price_inquiry.quotes.0.supplier_id', $supplierA->id);

        $this->actingAs($officerB, 'admin-api');
        $this->getJson("/admin/sales/price-inquiries/{$generalRequest->id}")
            ->assertOk()
            ->assertJsonPath('data.price_inquiry.quotes.0.supplier_id', $supplierB->id);

        $this->actingAs($printedOfficer, 'admin-api');
        $this->getJson("/admin/sales/price-inquiries/{$printedRequest->id}")->assertOk();
        $this->getJson("/admin/sales/price-inquiries/{$generalRequest->id}")->assertForbidden();

        $this->actingAs($saleViewer, 'admin-api');
        $this->getJson("/admin/sales/price-inquiries/{$generalRequest->id}")->assertOk();

        $this->actingAs($noAccess, 'admin-api');
        $this->getJson("/admin/sales/price-inquiries/{$generalRequest->id}")->assertForbidden();
    }

    public function test_price_inquiry_attach_is_manager_only_and_printed_restricted(): void
    {
        $manager = $this->makeAdmin(['supply.manager']);
        $officer = $this->makeAdmin(['supply.officer']);
        $printedOfficer = $this->makeAdmin(['supply.printed-officer']);

        $generalProduct = $this->makeProduct('General', 'general');
        $supplierNormal = $this->makeSupplier('Normal', false, $officer->id);
        $generalRequest = $this->makePriceInquiry($generalProduct);

        $this->actingAs($officer, 'admin-api');
        $this->postJson("/admin/supply/price-inquiries/{$generalRequest->id}/suppliers", [
            'supplier_id' => $supplierNormal->id,
        ])->assertForbidden();

        $this->actingAs($manager, 'admin-api');
        $this->postJson("/admin/supply/price-inquiries/{$generalRequest->id}/suppliers", [
            'supplier_id' => $supplierNormal->id,
        ])->assertOk();

        $this->putJson("/admin/supply/price-inquiries/{$generalRequest->id}/suppliers/{$supplierNormal->id}", [
            'price' => 90000,
            'lead_time_days' => 7,
        ])->assertForbidden();

        $this->actingAs($officer, 'admin-api');
        $this->putJson("/admin/supply/price-inquiries/{$generalRequest->id}/suppliers/{$supplierNormal->id}", [
            'price' => 90000,
            'lead_time_days' => 7,
        ])->assertOk();

        $printedProduct = $this->makeProduct('Printed', 'printed');
        $printedRequest = $this->makePriceInquiry($printedProduct);
        $printedSupplier = $this->makeSupplier('Printed Supplier', true, $printedOfficer->id);

        $this->actingAs($manager, 'admin-api');
        $this->postJson("/admin/supply/price-inquiries/{$printedRequest->id}/suppliers", [
            'supplier_id' => $supplierNormal->id,
        ])->assertStatus(422)->assertJsonValidationErrors('supplier_id');

        $this->postJson("/admin/supply/price-inquiries/{$printedRequest->id}/suppliers", [
            'supplier_id' => $printedSupplier->id,
        ])->assertOk();

        $this->deleteJson("/admin/supply/price-inquiries/{$printedRequest->id}/suppliers/{$printedSupplier->id}")
            ->assertOk();
    }
}
