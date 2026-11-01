<?php

namespace Tests\Feature;

use App\Actions\Bundle\CreateBundleAction;
use App\Actions\PreInvoice\SyncInvoiceStageAction;
use App\Actions\Production\DeliverSupplyOrderAction;
use App\Actions\Production\ScheduleProductionAction;
use App\Enums\DesignProjectStatus;
use App\Enums\InvoiceStatus;
use App\Enums\ProductionBatchSource;
use App\Enums\ProductionBatchStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Customer;
use App\Models\CustomerUser;
use App\Models\DesignProject;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\InvoiceItemComponent;
use App\Models\Lead;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\ProductionSlot;
use App\Models\RejectionReason;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\JalaliDate;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductionWarehouseTest extends TestCase
{
    use DatabaseMigrations;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Prod',
            'last_name' => 'Admin',
            'email' => 'prod'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeVariation(string $name, float $saleDollar, int $tierMax = 1000): Product
    {
        $parent = Product::create(['name' => $name.' Parent', 'slug' => Str::slug($name).'-p-'.Str::random(4)]);
        $variation = Product::create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::random(4), 'parent_id' => $parent->id]);

        $supplier = Supplier::create(['name' => 'Sup '.Str::random(4), 'status' => 'approved', 'is_active' => true]);

        $variation->suppliers()->syncWithoutDetaching([
            $supplier->id => ['is_primary' => true, 'inquiries_enabled' => true, 'max_capacity' => 100000, 'used_capacity' => 0],
        ]);

        $quote = SupplierQuote::create([
            'product_id' => $variation->id,
            'supplier_id' => $supplier->id,
            'can_supply' => true,
            'offered_price' => $saleDollar * 100000,
            'offered_price_dollar' => $saleDollar,
            'submitted_at' => now(),
        ]);

        $quote->leadTimes()->create(['max_quantity' => $tierMax, 'normal_days' => 5, 'vip_days' => 2]);

        Inquiry::create([
            'product_id' => $variation->id,
            'is_manual' => true,
            'request_code' => Inquiry::generateRequestCode(),
            'status' => 'approved',
            'sale_price_dollar' => $saleDollar,
        ]);

        return $variation;
    }

    protected function makeBundle(): Bundle
    {
        $a = $this->makeVariation('A', 1.0);
        $b = $this->makeVariation('B', 2.0);

        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Prod Bundle',
            'bundle_type' => 'odm',
            'minimum_order_quantity' => 1,
            'bom' => [
                ['product_id' => $a->id, 'quantity' => 2],
                ['product_id' => $b->id, 'quantity' => 1],
            ],
        ]);

        $bundle->update(['assemble_time' => 30]);

        return $bundle;
    }

    protected function makeInvoice(Bundle $bundle, int $quantity, string $status = 'finance_approved'): Invoice
    {
        $customer = Customer::create(['legal_name' => 'Test Co']);
        $user = User::create([
            'first_name' => 'A',
            'last_name' => 'B',
            'phone_number' => '0912'.random_int(1000000, 9999999),
            'email' => 'u'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $customerUser = CustomerUser::create([
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'organizational_unit' => 'hr',
            'organizational_position' => 'manager',
        ]);
        $lead = Lead::create([
            'customer_id' => $customer->id,
            'customer_user_id' => $customerUser->id,
            'stage' => 'pre_invoice',
            'pre_invoice_code' => (string) random_int(10000, 99999),
        ]);

        $invoice = Invoice::create([
            'lead_id' => $lead->id,
            'pre_invoice_code' => $lead->pre_invoice_code,
            'customer_id' => $customer->id,
            'customer_user_id' => $customerUser->id,
            'status' => $status,
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'online',
            'payment_mode' => 'full',
        ]);

        $item = $invoice->items()->create([
            'bundle_id' => $bundle->id,
            'quantity' => $quantity,
            'unit_price' => 100,
            'line_total' => 100 * $quantity,
            'delivery_timing' => 'normal',
        ]);

        foreach ($bundle->bomItems as $bomItem) {
            $item->components()->create([
                'product_id' => $bomItem->product_id,
                'quantity' => $bomItem->quantity * $quantity,
                'is_bom' => true,
            ]);
        }

        return $invoice->fresh('items');
    }

    protected function makeProductionSlots(int $days = 10, int $headcount = 10): void
    {
        for ($i = 0; $i < $days; $i++) {
            foreach ([1, 2, 3] as $shift) {
                ProductionSlot::create([
                    'date' => now()->addDays($i)->toDateString(),
                    'shift' => $shift,
                    'headcount' => $headcount,
                    'status' => 'open',
                    'total_capacity' => 480 * $headcount,
                    'critical_capacity' => (int) round(480 * $headcount * 0.30),
                    'consumed_capacity' => 0,
                ]);
            }
        }
    }

    protected function attachComponent(SupplyOrder $order, Product $product, int $quantity): InvoiceItemComponent
    {
        $component = InvoiceItemComponent::create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'ordered_quantity' => $quantity,
        ]);

        $order->update(['invoice_item_component_id' => $component->id]);
        $component->update(['supply_order_id' => $order->id]);

        return $component;
    }

    public function test_warehouse_crud_and_stock_adjust(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = $this->postJson('/admin/warehouses', ['name' => 'انبار مرکزی', 'is_main' => true])
            ->assertOk()
            ->json('data.warehouse');

        $this->assertTrue($warehouse['is_main']);

        $product = $this->makeVariation('Stocked', 1.0);

        $this->postJson('/admin/warehouse-stock/adjust', [
            'warehouse_id' => $warehouse['id'],
            'product_id' => $product->id,
            'quantity' => 50,
        ])->assertOk()->assertJsonPath('data.stock.on_hand', 50);

        $this->assertDatabaseHas('warehouse_stock', [
            'warehouse_id' => $warehouse['id'],
            'product_id' => $product->id,
            'on_hand' => 50,
        ]);
    }

    public function test_supply_order_delivery_receipts_stock_and_releases_capacity(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('Sup', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 60);

        $product->suppliers()->updateExistingPivot($supplier->id, ['used_capacity' => 60]);

        (new DeliverSupplyOrderAction)->execute($order);

        $this->assertDatabaseHas('warehouse_stock', [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'on_hand' => 60,
        ]);

        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'used_capacity' => 0,
        ]);

        $this->assertSame(SupplyOrderStatus::Delivered, $order->fresh()->status);
    }

    public function test_scheduling_creates_batches_units_and_consumes_capacity(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50);

        (new ScheduleProductionAction)->execute($invoice);

        // 50 units × 30 min = 1500 employee-minutes.
        $batch = ProductionBatch::firstOrFail();
        $this->assertSame(50, $batch->quantity);
        $this->assertSame(1500, $batch->capacity_minutes);
        $this->assertSame(ProductionBatchSource::Auto, $batch->source);
        $this->assertSame(ProductionBatchStatus::Queued, $batch->status);
        $this->assertSame(50, $batch->units()->count());

        $slot = ProductionSlot::orderBy('date')->orderBy('shift')->firstOrFail();
        $this->assertSame(1500, $slot->consumed_capacity);
    }

    public function test_scheduling_creates_supply_order_for_shortfall(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50);

        (new ScheduleProductionAction)->execute($invoice);

        // No stock → one supply order per product (the bundle's two products).
        $this->assertSame(2, SupplyOrder::count());
        $this->assertNotNull(SupplyOrder::first()->component);
    }

    public function test_cannot_open_a_slot_in_the_past(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/production-slots', [
            'date' => JalaliDate::toJalaliDate(now()->subDay()),
            'shift' => 1,
            'headcount' => 10,
        ])->assertStatus(422)->assertJsonValidationErrors('date');
    }

    public function test_cannot_edit_a_past_slot(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $slot = ProductionSlot::create([
            'date' => now()->subDay()->toDateString(),
            'shift' => 1,
            'headcount' => 10,
            'status' => 'open',
            'total_capacity' => 4800,
            'critical_capacity' => 1440,
            'consumed_capacity' => 0,
        ]);

        $this->putJson("/admin/production-slots/{$slot->id}", ['headcount' => 12])
            ->assertStatus(422)
            ->assertJsonValidationErrors('date');
    }

    public function test_production_slots_list_filters_by_jalali_date(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->makeProductionSlots(3);

        $tomorrow = JalaliDate::toJalaliDate(now()->addDay());

        $this->getJson("/admin/production-slots?from={$tomorrow}&to={$tomorrow}")
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_production_config_exposes_shifts_and_rates(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->getJson('/admin/production/config')
            ->assertOk()
            ->assertJsonPath('data.shifts.0.value', 1)
            ->assertJsonPath('data.shifts.0.start', '08:00')
            ->assertJsonPath('data.shifts.0.end', '16:00')
            ->assertJsonPath('data.shifts.0.minutes', 480)
            ->assertJsonPath('data.auto_fill_rate', 0.7)
            ->assertJsonPath('data.critical_rate', 0.3)
            ->assertJsonPath('data.horizon_days', 60)
            ->assertJsonPath('data.buffer_days', 1);
    }

    public function test_production_slot_capacity_is_computed(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $slot = $this->postJson('/admin/production-slots', [
            'date' => JalaliDate::toJalaliDate(now()->addDay()),
            'shift' => 1,
            'headcount' => 10,
        ])->assertOk()->json('data.slot');

        // 480 min × 10 = 4800; critical = 30%.
        $this->assertSame(4800, $slot['total_capacity']);
        $this->assertSame(1440, $slot['critical_capacity']);
        $this->assertSame(3360, $slot['auto_ceiling']);
    }

    public function test_finance_approved_transition_schedules_production(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');

        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])
            ->assertOk()
            ->assertJsonPath('data.invoice.status', 'finance_approved');

        $this->assertSame(1, ProductionBatch::count());
        $this->assertSame(50, ProductionBatch::first()->units()->count());
    }

    public function test_finance_approved_creates_design_projects(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');

        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $this->assertSame(1, DesignProject::count());

        $project = DesignProject::firstOrFail();
        $this->assertSame($invoice->items()->first()->id, $project->invoice_item_id);
        $this->assertSame(2, $project->items()->where('is_bom', true)->count());
        $this->assertNotNull($project->finalBrief);
    }

    public function test_approving_all_design_items_and_brief_sets_design_done(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $project = DesignProject::firstOrFail();

        foreach ($project->items as $item) {
            $this->putJson("/admin/design-projects/{$project->id}/items/{$item->id}", ['approved' => true])->assertOk();
        }

        $this->putJson("/admin/design-projects/{$project->id}/final-brief", ['approved' => true])->assertOk();

        $this->assertSame(DesignProjectStatus::Completed, $project->fresh()->status);
        $this->assertTrue($invoice->fresh()->design_done);
    }

    public function test_design_projects_list_returns_light_rows(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $response = $this->getJson('/admin/design-projects')
            ->assertOk()
            ->assertJsonPath('data.0.product_name', 'Prod Bundle')
            ->assertJsonPath('data.0.product_type', 'odm')
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.action.key', 'review')
            ->assertJsonPath('data.0.action.label', 'بررسی')
            ->assertJsonPath('data.0.progress.total', 2)
            ->assertJsonPath('meta.metrics.total_incoming_projects', 1);

        $row = $response->json('data.0');
        $this->assertArrayNotHasKey('items', $row);
        $this->assertArrayNotHasKey('final_brief', $row);
    }

    public function test_design_project_detail_exposes_parts_and_product_card(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $project = DesignProject::firstOrFail();

        $this->getJson("/admin/design-projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.product_name', 'Prod Bundle')
            ->assertJsonPath('data.project.bom_item_count', 2)
            ->assertJsonPath('data.project.parts.0.key', 'bom_review')
            ->assertJsonPath('data.project.parts.0.progress.total', 1)
            ->assertJsonPath('data.project.parts.4.key', 'final_brief')
            ->assertJsonPath('data.project.parts.4.progress.total', 1);
    }

    public function test_design_parts_expose_status_and_action(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $project = DesignProject::firstOrFail();

        $this->getJson("/admin/design-projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.parts.0.key', 'bom_review')
            ->assertJsonPath('data.project.parts.0.description', 'کنترل لیست اقلام سفارش‌شده')
            ->assertJsonPath('data.project.parts.0.status', 'not_started')
            ->assertJsonPath('data.project.parts.0.status_label', 'انجام نشده')
            ->assertJsonPath('data.project.parts.0.action.key', 'review')
            ->assertJsonPath('data.project.parts.0.done', false);

        // The BOM check is a project-level approve/log.
        $this->postJson("/admin/design-projects/{$project->id}/parts/bom_review/approve")
            ->assertOk()
            ->assertJsonPath('data.project.parts.0.status', 'design_approved')
            ->assertJsonPath('data.project.parts.0.done', true);
    }

    public function test_operations_stage_syncs_from_supply_and_design_flags(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'finance_approved');
        $invoice->update(['status' => InvoiceStatus::Supply->value]);

        // Only one flag set -> stays supply.
        $invoice->update(['supply_done' => true]);
        (new SyncInvoiceStageAction)->execute($invoice->fresh());
        $this->assertSame(InvoiceStatus::Supply, $invoice->fresh()->status);

        // Both flags set -> production.
        $invoice->update(['design_done' => true]);
        (new SyncInvoiceStageAction)->execute($invoice->fresh());
        $this->assertSame(InvoiceStatus::Production, $invoice->fresh()->status);
    }

    public function test_operations_stage_syncs_to_ready_for_delivery_when_batches_completed(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'finance_approved');
        $invoice->update(['status' => InvoiceStatus::Production->value]);

        $item = $invoice->items()->firstOrFail();

        ProductionBatch::create([
            'production_slot_id' => ProductionSlot::firstOrFail()->id,
            'invoice_item_id' => $item->id,
            'quantity' => 50,
            'capacity_minutes' => 1500,
            'source' => ProductionBatchSource::Auto->value,
            'status' => ProductionBatchStatus::Completed->value,
        ]);

        (new SyncInvoiceStageAction)->execute($invoice->fresh());
        $this->assertSame(InvoiceStatus::ReadyForDelivery, $invoice->fresh()->status);
    }

    public function test_cancel_releases_production_capacity(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');

        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $slot = ProductionSlot::orderBy('date')->orderBy('shift')->firstOrFail();
        $this->assertSame(1500, $slot->consumed_capacity);

        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'cancelled'])->assertOk();

        $this->assertSame(0, $slot->fresh()->consumed_capacity);
        $this->assertSame(ProductionBatchStatus::Cancelled, ProductionBatch::first()->status);
    }

    public function test_warehouse_show_and_delete(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Secondary', 'address' => 'Tehran', 'is_main' => false]);

        $this->getJson("/admin/warehouses/{$warehouse->id}")
            ->assertOk()
            ->assertJsonPath('data.warehouse.name', 'Secondary')
            ->assertJsonPath('data.warehouse.address', 'Tehran');

        $this->deleteJson("/admin/warehouses/{$warehouse->id}")->assertOk();
        $this->assertDatabaseMissing('warehouses', ['id' => $warehouse->id]);
    }

    public function test_main_warehouse_cannot_be_deleted(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $main = Warehouse::create(['name' => 'Main', 'is_main' => true]);

        $this->deleteJson("/admin/warehouses/{$main->id}")->assertStatus(409);
    }

    public function test_warehouse_users_assign_and_remove(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $admin = Admin::create([
            'first_name' => 'Ali',
            'last_name' => 'Ahmadi',
            'email' => 'ali'.Str::random(4).'@example.com',
            'phone' => '09120000000',
            'password' => bcrypt('password'),
        ]);

        $this->postJson("/admin/warehouses/{$warehouse->id}/users", ['admin_id' => $admin->id])
            ->assertOk()
            ->assertJsonPath('data.user.name', 'Ali Ahmadi')
            ->assertJsonPath('data.user.phone', '09120000000');

        $this->getJson("/admin/warehouses/{$warehouse->id}/users")
            ->assertOk()
            ->assertJsonPath('data.0.id', $admin->id);

        $this->deleteJson("/admin/warehouses/{$warehouse->id}/users/{$admin->id}")->assertOk();
        $this->assertDatabaseMissing('warehouse_admin', ['warehouse_id' => $warehouse->id, 'admin_id' => $admin->id]);
    }

    public function test_partial_supply_order_delivery(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('Partial', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $item = $this->attachComponent($order, $product, 100);
        $product->suppliers()->updateExistingPivot($supplier->id, ['used_capacity' => 100]);

        // Partial delivery keeps the order open.
        $this->postJson("/admin/supply-orders/{$order->id}/deliver", [
            'items' => [['id' => $item->id, 'delivered_quantity' => 40]],
        ])->assertOk()->assertJsonPath('data.supply_order.status', 'ordered');

        $this->assertDatabaseHas('warehouse_stock', ['warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'on_hand' => 40]);
        $this->assertDatabaseHas('product_supplier', ['product_id' => $product->id, 'supplier_id' => $supplier->id, 'used_capacity' => 60]);

        // Delivering the rest closes it.
        $this->postJson("/admin/supply-orders/{$order->id}/deliver")
            ->assertOk()
            ->assertJsonPath('data.supply_order.status', 'delivered');

        $this->assertDatabaseHas('warehouse_stock', ['warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'on_hand' => 100]);
        $this->assertDatabaseHas('product_supplier', ['product_id' => $product->id, 'supplier_id' => $supplier->id, 'used_capacity' => 0]);
    }

    public function test_supply_order_has_five_stages_and_finance_fields(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('Stage', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 10);

        $this->assertSame(5, $order->stages()->count());

        $this->putJson("/admin/supply-orders/{$order->id}", [
            'settlement_method' => 'credit',
            'invoice_type' => 'official',
            'net_total' => 1000000,
            'tax_amount' => 100000,
            'final_amount' => 1100000,
            'requested_amount' => 1100000,
            'payment_execution' => 'check',
            'check_beneficiary' => 'شرکت تست',
            'check_due_date' => '1405/02/12',
        ])->assertOk()
            ->assertJsonPath('data.supply_order.settlement_method', 'credit')
            ->assertJsonPath('data.supply_order.final_amount', 1100000)
            ->assertJsonPath('data.supply_order.check_beneficiary', 'شرکت تست');

        $this->postJson("/admin/supply-orders/{$order->id}/stages/buying", ['status' => 'done'])
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages_progress.done', 1)
            ->assertJsonPath('data.supply_order.stages_progress.total', 5)
            ->assertJsonPath('data.supply_order.stages.0.key', 'buying')
            ->assertJsonPath('data.supply_order.stages.0.status', 'done');
    }

    public function test_supplier_accept_request_finance_approval_and_payment(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('Fin', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 10);

        // Supplier accepts → buying in progress.
        $this->postJson("/admin/supply-orders/{$order->id}/accept")
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages.0.status', 'in_progress');

        // Supplier submits the invoice + amount (one action).
        $this->postJson("/admin/supply-orders/{$order->id}/requests", [
            'document_amount' => 5000000,
            'requested_amount' => 3000000,
        ])->assertOk()
            ->assertJsonPath('data.supply_order.document_amount', 5000000)
            ->assertJsonPath('data.supply_order.requested_amount', 3000000)
            ->assertJsonPath('data.supply_order.request.status', 'pending');

        $requestId = $order->fresh()->latestRequest->id;

        // Finance approves → buying done.
        $this->postJson("/admin/supply-orders/{$order->id}/requests/{$requestId}/approve")
            ->assertOk()
            ->assertJsonPath('data.supply_order.request.status', 'approved')
            ->assertJsonPath('data.supply_order.stages.0.status', 'done');

        // Finance pays less than requested.
        $this->postJson("/admin/supply-orders/{$order->id}/payments", ['amount' => 2000000, 'method' => 'bank_transfer'])
            ->assertOk()
            ->assertJsonPath('data.supply_order.paid_amount', 2000000);
    }

    public function test_supplier_can_reject_a_stage_with_reason(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('Rej', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 10);

        $reason = RejectionReason::create(['context' => 'supply_order', 'title' => 'دلیل رد', 'is_active' => true]);

        $this->postJson("/admin/supply-orders/{$order->id}/stages/warehouse_delivery/reject", [
            'rejection_reason_id' => $reason->id,
            'notes' => 'توضیح',
        ])->assertOk()
            ->assertJsonPath('data.supply_order.rejections.0.stage_key', 'warehouse_delivery')
            ->assertJsonPath('data.supply_order.rejections.0.rejection_reason_title', 'دلیل رد');
    }
}
