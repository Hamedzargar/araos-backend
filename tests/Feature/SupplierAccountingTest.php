<?php

namespace Tests\Feature;

use App\Actions\Supply\AdjustDelayedSupplyOrderFinanceAction;
use App\Enums\SupplierCreditStatus;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\Admin;
use App\Models\InvoiceItemComponent;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierCredit;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderPaymentOrder;
use App\Models\SupplyOrderRequest;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SupplierAccountingTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Supplier',
            'last_name' => 'Accounting',
            'email' => 'supplier-accounting'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeSupplier(string $name = 'Supplier'): Supplier
    {
        return Supplier::create([
            'name' => $name.' '.Str::random(4),
            'status' => 'approved',
            'is_active' => true,
            'is_profile_completed' => true,
        ]);
    }

    protected function makeSupplyOrder(Supplier $supplier, array $overrides = []): SupplyOrder
    {
        $warehouse = Warehouse::firstOrCreate(['is_main' => true], ['name' => 'Main']);

        return SupplyOrder::create(array_merge([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'settlement_method' => 'cash',
            'final_amount' => 0,
            'document_amount' => 0,
            'requested_amount' => 0,
        ], $overrides));
    }

    protected function makePaymentRequest(SupplyOrder $order, array $overrides = []): SupplyOrderRequest
    {
        return SupplyOrderRequest::create(array_merge([
            'supply_order_id' => $order->id,
            'status' => SupplyOrderRequestStatus::Approved->value,
            'document_amount' => $order->document_amount,
            'requested_amount' => $order->requested_amount,
            'system_amount' => $order->final_amount,
        ], $overrides));
    }

    protected function makePaymentOrder(SupplyOrderRequest $request, array $overrides = []): SupplyOrderPaymentOrder
    {
        return SupplyOrderPaymentOrder::create(array_merge([
            'supply_order_id' => $request->supply_order_id,
            'supply_order_request_id' => $request->id,
            'amount' => 0,
            'status' => SupplyOrderPaymentOrderStatus::Pending->value,
        ], $overrides));
    }

    public function test_supplier_list_metrics(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier('Metrics Supplier');

        $openOrder = $this->makeSupplyOrder($supplier, [
            'document_amount' => 1000,
            'requested_amount' => 1000,
        ]);
        $openRequest = $this->makePaymentRequest($openOrder);
        $this->makePaymentOrder($openRequest, [
            'amount' => 400,
            'status' => SupplyOrderPaymentOrderStatus::Paid->value,
            'paid_at' => now(),
        ]);
        $this->makePaymentOrder($openRequest, [
            'amount' => 600,
            'status' => SupplyOrderPaymentOrderStatus::Pending->value,
        ]);

        $settledOrder = $this->makeSupplyOrder($supplier, [
            'document_amount' => 500,
            'requested_amount' => 500,
        ]);
        $settledRequest = $this->makePaymentRequest($settledOrder);
        $this->makePaymentOrder($settledRequest, [
            'amount' => 500,
            'status' => SupplyOrderPaymentOrderStatus::Paid->value,
            'paid_at' => now(),
        ]);

        $this->getJson('/admin/supplier-accounting')
            ->assertOk()
            ->assertJsonPath('data.0.supplier.id', $supplier->id)
            ->assertJsonPath('data.0.total_purchase', 1500)
            ->assertJsonPath('data.0.total_paid', 900)
            ->assertJsonPath('data.0.open_purchase', 600)
            ->assertJsonPath('data.0.total_debt', 600)
            ->assertJsonPath('data.0.credit_balance', 0)
            ->assertJsonPath('data.0.open_orders_count', 1);
    }

    public function test_supplier_detail_tabs_and_status_filters(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier('Detail Supplier');

        $cashOrder = $this->makeSupplyOrder($supplier, [
            'settlement_method' => 'cash',
            'document_amount' => 1000,
            'requested_amount' => 1000,
        ]);
        $cashRequest = $this->makePaymentRequest($cashOrder);
        $this->makePaymentOrder($cashRequest, [
            'amount' => 400,
            'status' => SupplyOrderPaymentOrderStatus::Paid->value,
            'paid_at' => now(),
        ]);
        $this->makePaymentOrder($cashRequest, [
            'amount' => 600,
            'status' => SupplyOrderPaymentOrderStatus::Pending->value,
            'due_date' => now()->subDay()->toDateString(),
        ]);

        $creditOrder = $this->makeSupplyOrder($supplier, [
            'settlement_method' => 'credit',
            'document_amount' => 500,
            'requested_amount' => 500,
        ]);
        $creditRequest = $this->makePaymentRequest($creditOrder);
        $this->makePaymentOrder($creditRequest, [
            'amount' => 500,
            'status' => SupplyOrderPaymentOrderStatus::Paid->value,
            'paid_at' => now(),
        ]);

        $this->getJson("/admin/supplier-accounting/{$supplier->id}?settlement_method=cash")
            ->assertOk()
            ->assertJsonCount(1, 'data.orders')
            ->assertJsonPath('data.orders.0.id', $cashOrder->id)
            ->assertJsonPath('data.orders.0.status', 'overdue');

        $this->getJson("/admin/supplier-accounting/{$supplier->id}?settlement_method=credit")
            ->assertOk()
            ->assertJsonCount(1, 'data.orders')
            ->assertJsonPath('data.orders.0.id', $creditOrder->id)
            ->assertJsonPath('data.orders.0.status', 'settled');

        $this->getJson("/admin/supplier-accounting/{$supplier->id}?status=with_balance")
            ->assertOk()
            ->assertJsonCount(1, 'data.orders')
            ->assertJsonPath('data.orders.0.id', $cashOrder->id);

        $this->getJson("/admin/supplier-accounting/{$supplier->id}?status=settled")
            ->assertOk()
            ->assertJsonCount(1, 'data.orders')
            ->assertJsonPath('data.orders.0.id', $creditOrder->id);

        $this->getJson("/admin/supplier-accounting/{$supplier->id}?status=overdue")
            ->assertOk()
            ->assertJsonCount(1, 'data.orders')
            ->assertJsonPath('data.orders.0.id', $cashOrder->id);
    }

    public function test_cancelling_supply_order_creates_supplier_credit(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier('Cancel Supplier');
        $order = $this->makeSupplyOrder($supplier, [
            'can_be_cancelled' => true,
            'document_amount' => 1000,
            'requested_amount' => 1000,
        ]);
        $request = $this->makePaymentRequest($order);

        $paid = $this->makePaymentOrder($request, [
            'amount' => 400,
            'status' => SupplyOrderPaymentOrderStatus::Paid->value,
            'paid_at' => now(),
        ]);
        $pending = $this->makePaymentOrder($request, [
            'amount' => 600,
            'status' => SupplyOrderPaymentOrderStatus::Pending->value,
        ]);

        $this->postJson("/admin/supply-orders/{$order->id}/cancel")->assertOk();

        $this->assertSame(SupplyOrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(SupplyOrderPaymentOrderStatus::Paid, $paid->fresh()->status);
        $this->assertSame(SupplyOrderPaymentOrderStatus::Cancelled, $pending->fresh()->status);

        $credit = SupplierCredit::firstOrFail();
        $this->assertSame($supplier->id, $credit->supplier_id);
        $this->assertSame($order->id, $credit->source_supply_order_id);
        $this->assertSame(400.0, (float) $credit->amount);
        $this->assertSame(400.0, (float) $credit->remaining_amount);
        $this->assertSame(SupplierCreditStatus::Open, $credit->status);

        $this->getJson('/admin/supplier-accounting')
            ->assertOk()
            ->assertJsonPath('data.0.credit_balance', 400)
            ->assertJsonPath('data.0.total_debt', 0);
    }

    public function test_apply_supplier_credit_endpoint_is_not_available(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier('Credit Supplier');
        $credit = SupplierCredit::create([
            'supplier_id' => $supplier->id,
            'amount' => 400,
            'remaining_amount' => 400,
            'status' => SupplierCreditStatus::Open->value,
        ]);

        $order = $this->makeSupplyOrder($supplier, [
            'document_amount' => 1000,
            'requested_amount' => 1000,
        ]);

        $this->postJson("/admin/supplier-accounting/credits/{$credit->id}/apply", [
            'supply_order_id' => $order->id,
            'amount' => 400,
        ])->assertNotFound();
    }

    public function test_supplier_accounting_requires_permission(): void
    {
        Permission::firstOrCreate([
            'name' => 'supplier-accounting.view',
            'guard_name' => 'admin-api',
        ]);

        $admin = Admin::create([
            'first_name' => 'No',
            'last_name' => 'Permission',
            'email' => 'no-permission'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $this->actingAs($admin, 'admin-api')
            ->getJson('/admin/supplier-accounting')
            ->assertStatus(403);
    }

    public function test_cash_shortfall_resourced_to_new_supplier_creates_overpayment_credit(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $original = $this->makeSupplier('Original Supplier');
        $new = $this->makeSupplier('New Supplier');

        $product = Product::create(['name' => 'P', 'slug' => 'p-'.Str::random(4)]);

        $parentComponent = InvoiceItemComponent::create([
            'product_id' => $product->id,
            'quantity' => 25,
            'ordered_quantity' => 25,
            'is_bom' => true,
        ]);

        $parent = $this->makeSupplyOrder($original, [
            'settlement_method' => 'cash',
            'document_amount' => 52550000,
            'requested_amount' => 35600000,
            'final_amount' => 52250000,
            'missing_quantity' => 10,
            'damaged_quantity' => 0,
            'invoice_item_component_id' => $parentComponent->id,
        ]);
        $parentComponent->update(['supply_order_id' => $parent->id]);

        $request = $this->makePaymentRequest($parent);
        $this->makePaymentOrder($request, [
            'amount' => 45600000,
            'status' => SupplyOrderPaymentOrderStatus::Paid->value,
            'paid_at' => now(),
        ]);

        $childComponent = InvoiceItemComponent::create([
            'product_id' => $product->id,
            'quantity' => 10,
            'ordered_quantity' => 10,
            'is_bom' => true,
        ]);

        $child = $this->makeSupplyOrder($new, [
            'parent_supply_order_id' => $parent->id,
            'settlement_method' => 'cash',
            'document_amount' => 0,
            'requested_amount' => 0,
            'invoice_item_component_id' => $childComponent->id,
        ]);
        $childComponent->update(['supply_order_id' => $child->id]);

        (new AdjustDelayedSupplyOrderFinanceAction)->execute($parent->fresh(), 10, auth('admin-api')->id());

        $credit = SupplierCredit::firstOrFail();
        $this->assertSame($original->id, $credit->supplier_id);
        $this->assertSame($parent->id, $credit->source_supply_order_id);
        $this->assertSame(13950000.0, (float) $credit->amount);
        $this->assertSame(13950000.0, (float) $credit->remaining_amount);
        $this->assertSame(SupplierCreditStatus::Open, $credit->status);

        $this->getJson("/admin/supplier-accounting/{$original->id}")
            ->assertOk()
            ->assertJsonPath('data.summary.total_purchase', 31650000)
            ->assertJsonPath('data.summary.total_paid', 45600000)
            ->assertJsonPath('data.summary.overpaid_amount', 13950000)
            ->assertJsonPath('data.summary.credit_balance', 13950000)
            ->assertJsonPath('data.summary.total_debt', 0)
            ->assertJsonPath('data.orders.0.overpaid_amount', 13950000)
            ->assertJsonPath('data.orders.0.status', 'overpaid')
            ->assertJsonPath('data.orders.0.status_label', 'اضافه پرداخت');

        $this->getJson("/admin/supplier-accounting/{$original->id}?status=overpaid")
            ->assertOk()
            ->assertJsonCount(1, 'data.orders')
            ->assertJsonPath('data.orders.0.id', $parent->id);
    }

    public function test_parent_and_child_supply_orders_do_not_double_count_debt(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $original = $this->makeSupplier('Original Supplier');
        $new = $this->makeSupplier('New Supplier');

        $product = Product::create(['name' => 'P', 'slug' => 'p-'.Str::random(4)]);

        $parentComponent = InvoiceItemComponent::create([
            'product_id' => $product->id,
            'quantity' => 10,
            'ordered_quantity' => 10,
            'is_bom' => true,
        ]);

        $parent = $this->makeSupplyOrder($original, [
            'settlement_method' => 'cash',
            'document_amount' => 1000,
            'requested_amount' => 1000,
            'missing_quantity' => 4,
            'damaged_quantity' => 0,
            'invoice_item_component_id' => $parentComponent->id,
        ]);
        $parentComponent->update(['supply_order_id' => $parent->id]);

        $childComponent = InvoiceItemComponent::create([
            'product_id' => $product->id,
            'quantity' => 4,
            'ordered_quantity' => 4,
            'is_bom' => true,
        ]);

        $child = $this->makeSupplyOrder($new, [
            'parent_supply_order_id' => $parent->id,
            'settlement_method' => 'cash',
            'document_amount' => 400,
            'requested_amount' => 400,
            'invoice_item_component_id' => $childComponent->id,
        ]);
        $childComponent->update(['supply_order_id' => $child->id]);

        $this->getJson("/admin/supplier-accounting/{$original->id}")
            ->assertOk()
            ->assertJsonPath('data.summary.total_purchase', 600)
            ->assertJsonPath('data.summary.open_purchase', 600)
            ->assertJsonPath('data.summary.total_debt', 600);

        $this->getJson("/admin/supplier-accounting/{$new->id}")
            ->assertOk()
            ->assertJsonPath('data.summary.total_purchase', 400)
            ->assertJsonPath('data.summary.open_purchase', 400)
            ->assertJsonPath('data.summary.total_debt', 400);
    }

    public function test_cancel_supply_order_stores_optional_cancellation_notes(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier('Notes Supplier');

        $withNotes = $this->makeSupplyOrder($supplier, ['can_be_cancelled' => true]);
        $this->postJson("/admin/supply-orders/{$withNotes->id}/cancel", [
            'cancellation_notes' => '  cancelled by admin  ',
        ])->assertOk()
            ->assertJsonPath('data.supply_order.status', SupplyOrderStatus::Cancelled->value)
            ->assertJsonPath('data.supply_order.cancellation_notes', 'cancelled by admin');

        $this->assertSame('cancelled by admin', $withNotes->fresh()->cancellation_notes);

        $withoutNotes = $this->makeSupplyOrder($supplier, ['can_be_cancelled' => true]);
        $this->postJson("/admin/supply-orders/{$withoutNotes->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.supply_order.cancellation_notes', null);

        $blank = $this->makeSupplyOrder($supplier, ['can_be_cancelled' => true]);
        $this->postJson("/admin/supply-orders/{$blank->id}/cancel", [
            'cancellation_notes' => '   ',
        ])->assertStatus(422)->assertJsonValidationErrors('cancellation_notes');

        $this->assertNotSame(SupplyOrderStatus::Cancelled, $blank->fresh()->status);
    }
}
