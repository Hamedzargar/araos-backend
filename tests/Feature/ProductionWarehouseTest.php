<?php

namespace Tests\Feature;

use App\Actions\Bundle\CreateBundleAction;
use App\Actions\PreInvoice\RecordInvoicePaymentAction;
use App\Actions\PreInvoice\ReleaseInvoiceCapacityAction;
use App\Actions\PreInvoice\SyncInvoiceStageAction;
use App\Actions\Production\ScheduleProductionAction;
use App\Actions\SupplierAccounting\AdjustRejectedComplementaryOrderFinanceAction;
use App\Enums\DesignProjectStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRole;
use App\Enums\PaymentStatus;
use App\Enums\ProductionBatchSource;
use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionScrapRequestStatus;
use App\Enums\StockReservationStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\CrmQualificationQuestion;
use App\Models\Customer;
use App\Models\CustomerUser;
use App\Models\DesignProject;
use App\Models\DesignSnapshot;
use App\Models\HappyCall;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\InvoiceItemComponent;
use App\Models\Lead;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\ProductionScrapRequest;
use App\Models\ProductionSlot;
use App\Models\ProductionStop;
use App\Models\RejectionReason;
use App\Models\StockReservation;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderRequest;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Notifications\SupplyOrderDeliveryDateChangedNotification;
use App\Support\AppSettings;
use App\Support\JalaliDate;
use App\Support\NotificationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductionWarehouseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(AppSettings::class)->set('crm.happy_call_delay_days', 0);
    }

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

    protected function assignHappyCallSpecialist(Invoice $invoice): Admin
    {
        $role = Role::firstOrCreate(['name' => 'crm-specialist', 'guard_name' => 'admin-api']);

        $specialist = Admin::create([
            'first_name' => 'CRM',
            'last_name' => 'Specialist',
            'email' => 'crm'.Str::random(6).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $specialist->assignRole($role);

        HappyCall::where('invoice_id', $invoice->id)
            ->update(['crm_specialist_id' => $specialist->id, 'assigned_at' => now()]);

        return $specialist;
    }

    protected function makeDesignAdmin(array $permissions): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Design',
            'last_name' => Str::random(4),
            'email' => 'design'.Str::random(6).'@example.com',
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

    protected function makeVariation(string $name, float $saleDollar, int $tierMax = 1000): Product
    {
        $parent = Product::create(['name' => $name.' Parent', 'slug' => Str::slug($name).'-p-'.Str::random(4)]);
        $variation = Product::create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::random(4), 'parent_id' => $parent->id]);

        $supplier = Supplier::create(['name' => 'Sup '.Str::random(4), 'status' => 'approved', 'is_active' => true, 'is_profile_completed' => true]);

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
            'stage' => 'funnel_4',
            'lead_code' => (string) random_int(10000, 99999),
        ]);

        $invoice = Invoice::create([
            'lead_id' => $lead->id,
            'pre_invoice_code' => $lead->lead_code,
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
            'supplier_approved' => true,
        ]);

        $order->update(['invoice_item_component_id' => $component->id]);
        $component->update(['supply_order_id' => $order->id]);

        return $component;
    }

    protected function completeBuying(SupplyOrder $order): void
    {
        $order->update([
            'requires_finance_approval' => false,
            'finance_status' => 'approved',
            'finance_approved_at' => now(),
            'supplier_accepted_at' => now(),
        ]);

        $order->stages()
            ->where('key', 'buying')
            ->update(['status' => 'done', 'completed_at' => now()]);
    }

    protected function makeFinanceSupplyOrder(): SupplyOrder
    {
        $warehouse = Warehouse::firstOrCreate(
            ['is_main' => true],
            ['name' => 'Main'],
        );

        $product = $this->makeVariation('Finance Supply '.Str::random(4), 1.0);
        $supplier = $product->primarySupplier()->firstOrFail();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'net_total' => 1000,
            'tax_amount' => 0,
            'final_amount' => 1000,
        ]);

        $this->attachComponent($order, $product, 10);

        return $order->fresh(['supplier', 'stages', 'component']);
    }

    protected function uploadReceipt(string $name = 'receipt.pdf'): int
    {
        return $this->postJson('/admin/media/upload', [
            'file' => UploadedFile::fake()->create($name, 100, 'application/pdf'),
        ])->assertCreated()->json('media.id');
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

    public function test_supply_order_delivery_releases_capacity_and_approval_receipts_stock(): void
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
        $this->completeBuying($order);

        $product->suppliers()->updateExistingPivot($supplier->id, ['used_capacity' => 60]);

        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk();

        // The promise date does not release capacity or stock.
        $this->assertSame(SupplyOrderStatus::Ordered, $order->fresh()->status);
        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'used_capacity' => 60,
        ]);

        // Warehouse approval records the receipt, releases capacity, and receipts stock.
        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted',
            'delivered_quantity' => 60,
        ])->assertOk()
            ->assertJsonPath('data.supply_order.warehouse_status', 'accepted');

        $this->assertSame(SupplyOrderStatus::Delivered, $order->fresh()->status);
        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'used_capacity' => 0,
        ]);
        $this->assertDatabaseHas('warehouse_stock', [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'on_hand' => 60,
        ]);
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
        $this->assertSame(ProductionBatchStatus::WaitingForWarehouseReceipt, $batch->status);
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

    public function test_approve_items_is_blocked_until_supply_orders_are_received(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 10);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $item = $batch->items()->firstOrFail();
        $payload = [
            'items' => [[
                'product_id' => $item->product_id,
                'accepted_quantity' => $item->required_quantity,
            ]],
        ];

        // Nothing received yet: the batch cannot be approved.
        $this->postJson("/admin/production-batches/{$batch->id}/approve-items", $payload)
            ->assertStatus(422);

        foreach (SupplyOrder::where('invoice_id', $invoice->id)->get() as $order) {
            $this->completeBuying($order);
            $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
                'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
                'deliverer_name' => 'علی',
            ])->assertOk();
            $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
                'status' => 'accepted',
                'delivered_quantity' => $order->component->ordered_quantity,
            ])->assertOk();
        }

        $this->postJson("/admin/production-batches/{$batch->id}/approve-items", $payload)
            ->assertOk()
            ->assertJsonPath('data.batch.status', 'waiting_for_production_line');
    }

    public function test_approve_items_is_blocked_until_design_brief_is_approved(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 10, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $batch = ProductionBatch::firstOrFail();
        $item = $batch->items()->firstOrFail();
        $payload = [
            'items' => [[
                'product_id' => $item->product_id,
                'accepted_quantity' => $item->required_quantity,
            ]],
        ];

        $brief = $batch->invoiceItem->designProject->finalBrief;
        $brief->update(['approved_at' => null]);

        // The brief gate runs before the stock checks.
        $this->postJson("/admin/production-batches/{$batch->id}/approve-items", $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('brief');

        // With the brief approved the gate is gone; stock is still the blocker.
        $brief->update(['approved_at' => now()]);

        $this->postJson("/admin/production-batches/{$batch->id}/approve-items", $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('items');
    }

    public function test_batch_detail_exposes_design_brief_snapshots(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 10, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $batch = ProductionBatch::firstOrFail();
        $brief = $batch->invoiceItem->designProject->finalBrief;

        $brief->update(['snapshots' => [
            'brief_description' => 'بریف اجرایی تست',
            'brief_gallery' => [
                ['id' => 1, 'url' => 'https://example.test/brief-1.png'],
                ['id' => 2, 'url' => 'https://example.test/brief-2.png'],
            ],
        ]]);

        $this->getJson("/admin/production-batches/{$batch->id}")
            ->assertOk()
            ->assertJsonPath('data.batch.brief.description', 'بریف اجرایی تست')
            ->assertJsonCount(2, 'data.batch.brief.gallery')
            ->assertJsonPath('data.batch.brief.gallery.0.url', 'https://example.test/brief-1.png')
            ->assertJsonPath('data.batch.brief.image', 'https://example.test/brief-1.png')
            ->assertJsonPath('data.batch.brief.approved', true)
            ->assertJsonPath('data.batch.bundle.name', 'Prod Bundle')
            ->assertJsonPath('data.batch.customer.legal_name', 'Test Co');
    }

    public function test_batch_brief_description_uses_bundle_brief_description(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $bundle->update([
            'brief_description' => 'BRIEF ONLY',
            'sale_description' => 'SALE ONLY',
            'site_description' => 'SITE ONLY',
        ]);

        $invoice = $this->makeInvoice($bundle, 10, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $batch = ProductionBatch::firstOrFail();

        $this->getJson("/admin/production-batches/{$batch->id}")
            ->assertOk()
            ->assertJsonPath('data.batch.brief.description', 'BRIEF ONLY');
    }

    public function test_batch_detail_returns_empty_brief_when_unapproved(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 10, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $batch = ProductionBatch::firstOrFail();
        $batch->invoiceItem->designProject->finalBrief->update([
            'snapshots' => [
                'brief_description' => 'نسخه تایید نشده',
                'brief_gallery' => [['id' => 1, 'url' => 'https://example.test/x.png']],
            ],
            'approved_at' => null,
        ]);

        $this->getJson("/admin/production-batches/{$batch->id}")
            ->assertOk()
            ->assertJsonPath('data.batch.brief.approved', false)
            ->assertJsonPath('data.batch.brief.approved_at', null)
            ->assertJsonPath('data.batch.brief.description', null)
            ->assertJsonPath('data.batch.brief.image', null)
            ->assertJsonPath('data.batch.brief.notes', null)
            ->assertJsonCount(0, 'data.batch.brief.gallery')
            ->assertJsonCount(0, 'data.batch.brief.files');
    }

    public function test_batch_exposes_warehouse_receipt_readiness_per_item(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 10);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $item = $batch->items()->firstOrFail();

        $this->getJson("/admin/production-batches/{$batch->id}")
            ->assertOk()
            ->assertJsonPath('data.batch.warehouse_receipt_ready', false)
            ->assertJsonPath('data.batch.items.0.reserved_quantity', 0)
            ->assertJsonPath('data.batch.items.0.shortage_quantity', $item->required_quantity)
            ->assertJsonPath('data.batch.items.0.is_ready', false);

        foreach (SupplyOrder::where('invoice_id', $invoice->id)->get() as $order) {
            $this->completeBuying($order);
            $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
                'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
                'deliverer_name' => 'علی',
            ])->assertOk();
            $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
                'status' => 'accepted',
                'delivered_quantity' => $order->component->ordered_quantity,
            ])->assertOk();
        }

        $this->getJson("/admin/production-batches/{$batch->id}")
            ->assertOk()
            ->assertJsonPath('data.batch.warehouse_receipt_ready', true)
            ->assertJsonPath('data.batch.items.0.reserved_quantity', $item->required_quantity)
            ->assertJsonPath('data.batch.items.0.shortage_quantity', 0)
            ->assertJsonPath('data.batch.items.0.is_ready', true);
    }

    public function test_supply_order_receipt_reserves_stock_for_the_invoice(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 10);
        (new ScheduleProductionAction)->execute($invoice);

        $order = SupplyOrder::where('invoice_id', $invoice->id)->firstOrFail();
        $component = $order->component;
        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk();
        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted',
            'delivered_quantity' => $component->ordered_quantity,
        ])->assertOk();

        $this->assertDatabaseHas('warehouse_stock', [
            'warehouse_id' => $warehouse->id,
            'product_id' => $component->product_id,
            'on_hand' => $component->ordered_quantity,
            'reserved' => $component->ordered_quantity,
        ]);
        $this->assertDatabaseHas('stock_reservations', [
            'invoice_id' => $invoice->id,
            'product_id' => $component->product_id,
            'supply_order_id' => $order->id,
            'quantity' => $component->ordered_quantity,
            'status' => StockReservationStatus::Reserved->value,
        ]);

        // A second invoice cannot consume the first invoice's reserved stock.
        $second = $this->makeInvoice($bundle, 10);
        (new ScheduleProductionAction)->execute($second);

        $secondOrder = SupplyOrder::where('invoice_id', $second->id)
            ->whereHas('component', fn ($query) => $query->where('product_id', $component->product_id))
            ->firstOrFail();

        $this->assertSame($component->ordered_quantity, $secondOrder->component->ordered_quantity);
    }

    public function test_no_supply_order_is_created_when_stock_covers_the_component(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        foreach ($bundle->bomItems as $bomItem) {
            WarehouseStock::create([
                'warehouse_id' => $warehouse->id,
                'product_id' => $bomItem->product_id,
                'on_hand' => 1000,
                'reserved' => 0,
            ]);
        }

        $invoice = $this->makeInvoice($bundle, 10);
        (new ScheduleProductionAction)->execute($invoice);

        $this->assertSame(0, SupplyOrder::count());
        $this->assertSame(2, StockReservation::where('invoice_id', $invoice->id)
            ->where('status', StockReservationStatus::Reserved->value)
            ->count());

        $batch = ProductionBatch::firstOrFail();
        $item = $batch->items()->firstOrFail();

        $this->postJson("/admin/production-batches/{$batch->id}/approve-items", [
            'items' => [[
                'product_id' => $item->product_id,
                'accepted_quantity' => $item->required_quantity,
            ]],
        ])->assertOk();

        $this->assertDatabaseHas('warehouse_stock', [
            'warehouse_id' => $warehouse->id,
            'product_id' => $item->product_id,
            'on_hand' => 1000 - $item->required_quantity,
            'reserved' => 0,
        ]);
    }

    public function test_cancelling_invoice_releases_stock_reservations(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 10);
        (new ScheduleProductionAction)->execute($invoice);

        $order = SupplyOrder::where('invoice_id', $invoice->id)->firstOrFail();
        $component = $order->component;
        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk();
        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted',
            'delivered_quantity' => $component->ordered_quantity,
        ])->assertOk();

        (new ReleaseInvoiceCapacityAction)->execute($invoice);

        $this->assertDatabaseHas('stock_reservations', [
            'invoice_id' => $invoice->id,
            'product_id' => $component->product_id,
            'status' => StockReservationStatus::Released->value,
        ]);
        $this->assertDatabaseHas('warehouse_stock', [
            'warehouse_id' => $warehouse->id,
            'product_id' => $component->product_id,
            'reserved' => 0,
        ]);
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
            ->assertJsonPath('data.0.progress.total', 3)
            ->assertJsonPath('data.0.progress.approved', 3)
            ->assertJsonPath('data.0.progress.remaining', 0)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.from', 1)
            ->assertJsonPath('meta.to', 1)
            ->assertJsonPath('meta.metrics.total_incoming_projects', 1);

        $row = $response->json('data.0');
        $this->assertArrayNotHasKey('items', $row);
        $this->assertArrayNotHasKey('final_brief', $row);
    }

    public function test_design_list_progress_counts_actionable_rows_and_brief(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $project = DesignProject::firstOrFail();
        $item = $project->items()->orderBy('id')->firstOrFail();

        // One component now needs a design action (design-first) and is not approved yet.
        $item->update(['is_custom_print' => true]);

        $this->getJson('/admin/design-projects')
            ->assertOk()
            ->assertJsonPath('data.0.progress.total', 3)       // 2 component rows + brief
            ->assertJsonPath('data.0.progress.approved', 2)    // plain row + approved brief
            ->assertJsonPath('data.0.progress.remaining', 1);  // the design-first row

        $item->update(['approved_at' => now()]);

        $this->getJson('/admin/design-projects')
            ->assertOk()
            ->assertJsonPath('data.0.progress.approved', 3)
            ->assertJsonPath('data.0.progress.remaining', 0);
    }

    public function test_auto_approved_brief_with_supply_first_row_is_done(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $project = DesignProject::firstOrFail();
        $item = $project->items()->orderBy('id')->firstOrFail();

        // Supply-first needs_file row (cloud) that design does not need to act on.
        $item->update(['is_cloud' => true]);

        $this->getJson('/admin/design-projects')
            ->assertOk()
            ->assertJsonPath('data.0.progress.total', 3)
            ->assertJsonPath('data.0.progress.approved', 3)
            ->assertJsonPath('data.0.progress.remaining', 0);

        // A supplier rejection flips it back to "needs design action".
        $item->update(['supplier_design_approved' => false]);

        $this->getJson('/admin/design-projects')
            ->assertOk()
            ->assertJsonPath('data.0.progress.remaining', 1);
    }

    public function test_design_list_progress_counts_mandatory_row_when_order_has_alternative(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $project = DesignProject::firstOrFail();
        $items = $project->items()->orderBy('id')->get();

        // A mandatory row becomes design-first only when the order uses an
        // alternative (a substituted sibling).
        $items[0]->update(['check_mode' => 'mandatory']);
        $items[1]->update(['design_control_status' => 'substituted']);

        $this->getJson('/admin/design-projects')
            ->assertOk()
            ->assertJsonPath('data.0.progress.remaining', 1);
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
            ->assertJsonPath('data.project.parts.0.key', 'needs_file')
            ->assertJsonPath('data.project.parts.0.progress.total', 0)
            ->assertJsonPath('data.project.parts.3.key', 'final_brief')
            ->assertJsonPath('data.project.parts.3.progress.total', 1);
    }

    public function test_substituting_product_resets_final_brief_to_pending(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 10, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $project = DesignProject::firstOrFail();
        $brief = $project->finalBrief()->firstOrFail();
        $this->assertNotNull($brief->approved_at);

        $item = $project->items()->firstOrFail();
        $alternative = $this->makeVariation('Alt', 3.0);

        $this->putJson("/admin/design-projects/{$project->id}/items/{$item->id}", [
            'design_control_status' => 'substituted',
            'substituted_product_id' => $alternative->id,
        ])->assertOk();

        $this->assertNull($brief->fresh()->approved_at);
        $this->assertNotSame(DesignProjectStatus::Completed, $project->fresh()->status);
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
            ->assertJsonPath('data.project.parts.0.key', 'needs_file')
            ->assertJsonPath('data.project.parts.0.status', 'not_applicable')
            ->assertJsonPath('data.project.parts.0.applicable', false)
            ->assertJsonPath('data.project.parts.1.key', 'custom_print')
            ->assertJsonPath('data.project.parts.1.status', 'not_applicable')
            ->assertJsonPath('data.project.parts.2.key', 'branding')
            ->assertJsonPath('data.project.parts.2.status', 'not_applicable')
            ->assertJsonPath('data.project.parts.3.key', 'final_brief')
            ->assertJsonPath('data.project.parts.3.status', 'design_approved')
            ->assertJsonPath('data.project.parts.3.done', true);
    }

    public function test_design_component_exposes_original_bom_product(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $project = DesignProject::firstOrFail();
        $item = $project->items()->firstOrFail();

        $bomItem = $bundle->bomItems()->orderBy('id')->firstOrFail();
        $originalProduct = $bomItem->product;
        $alternative = $this->makeVariation('Alt', 3.0);

        $item->update([
            'bundle_bom_item_id' => $bomItem->id,
            'product_id' => $alternative->id,
            'substituted_product_id' => $alternative->id,
            'design_control_status' => 'substituted',
        ]);

        $response = $this->getJson("/admin/design-projects/{$project->id}")->assertOk();
        $row = collect($response->json('data.project.items'))->firstWhere('id', $item->id);

        $this->assertSame($originalProduct->id, $row['bom_product']['id']);
        $this->assertSame($originalProduct->displayName(), $row['bom_product']['name']);
        $this->assertSame($alternative->id, $row['product']['id']);
        $this->assertSame($alternative->id, $row['substituted_product']['id']);
    }

    public function test_design_project_items_expose_part_membership_status_and_action(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $project = DesignProject::firstOrFail();
        $items = $project->items()->orderBy('id')->get();

        $rows = fn () => collect(
            $this->getJson("/admin/design-projects/{$project->id}")->assertOk()->json('data.project.items')
        )->keyBy('id');

        // Plain BOM rows: no design part, no action.
        $plain = $rows()[$items[0]->id];
        $this->assertNull($plain['part_key']);
        $this->assertSame('not_applicable', $plain['part_status']);
        $this->assertSame('none', $plain['part_action']['key']);
        $this->assertFalse($plain['can_act']);

        // needs_file (cloud) -> not started, review.
        $items[0]->update(['is_cloud' => true]);
        $needsFile = $rows()[$items[0]->id];
        $this->assertSame('needs_file', $needsFile['part_key']);
        $this->assertSame('not_started', $needsFile['part_status']);
        $this->assertSame('review', $needsFile['part_action']['key']);
        $this->assertTrue($needsFile['can_act']);

        // Branding wins over custom print.
        $items[1]->update(['is_custom_print' => true, 'is_branding' => true]);
        $branding = $rows()[$items[1]->id];
        $this->assertSame('branding', $branding['part_key']);
        $this->assertSame('انجام نشده', $branding['part_status_label']);

        // Supplier rejection.
        $items[0]->update(['supplier_design_approved' => false]);
        $rejected = $rows()[$items[0]->id];
        $this->assertSame('supplier_rejected', $rejected['part_status']);
        $this->assertSame('view', $rejected['part_action']['key']);
        $this->assertTrue($rejected['can_act']);

        // Supplier approval is terminal.
        $items[0]->update(['supplier_design_approved' => null, 'supplier_approved' => true]);
        $approved = $rows()[$items[0]->id];
        $this->assertSame('supplier_approved', $approved['part_status']);
        $this->assertFalse($approved['can_act']);
    }

    public function test_design_item_file_replacement_maps_to_snapshot_file(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $project = DesignProject::firstOrFail();
        $item = $project->items()->orderBy('id')->firstOrFail();

        $item->update(['snapshots' => ['files' => [
            ['id' => 9001, 'file_name' => 'die-cut.pdf', 'url' => 'https://example.test/9001', 'title' => 'قالب برش', 'reupload_on_replacement' => true],
            ['id' => 9002, 'file_name' => 'template.pdf', 'url' => 'https://example.test/9002', 'title' => 'قالب چاپ', 'reupload_on_replacement' => false],
        ]]]);

        $first = $this->uploadReceipt('replacement-1.pdf');
        $second = $this->uploadReceipt('replacement-2.pdf');

        // A snapshot file that does not belong to the row is rejected.
        $this->putJson("/admin/design-projects/{$project->id}/items/{$item->id}", [
            'files' => [['snapshot_file_id' => 123456, 'media_id' => $first]],
        ])->assertStatus(422)->assertJsonValidationErrors('files.0.snapshot_file_id');

        $this->putJson("/admin/design-projects/{$project->id}/items/{$item->id}", [
            'files' => [
                ['snapshot_file_id' => 9001, 'media_id' => $first],
                ['snapshot_file_id' => 9002, 'media_id' => $second],
            ],
        ])->assertOk();

        $row = collect(
            $this->getJson("/admin/design-projects/{$project->id}")->assertOk()->json('data.project.items')
        )->firstWhere('id', $item->id);

        $files = collect($row['files'])->keyBy('id');
        $this->assertSame(9001, $files[$first]['snapshot_file_id']);
        $this->assertSame('قالب برش', $files[$first]['title']);
        $this->assertSame(9002, $files[$second]['snapshot_file_id']);
        $this->assertSame('قالب چاپ', $files[$second]['title']);
    }

    public function test_design_item_media_ids_map_ordered_to_snapshot_files(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $project = DesignProject::firstOrFail();
        $item = $project->items()->orderBy('id')->firstOrFail();

        $item->update(['snapshots' => ['files' => [
            ['id' => 9101, 'file_name' => 'a.pdf', 'url' => 'https://example.test/a', 'title' => 'اول', 'reupload_on_replacement' => false],
            ['id' => 9102, 'file_name' => 'b.pdf', 'url' => 'https://example.test/b', 'title' => 'دوم', 'reupload_on_replacement' => false],
        ]]]);

        $first = $this->uploadReceipt('a2.pdf');
        $second = $this->uploadReceipt('b2.pdf');

        $this->putJson("/admin/design-projects/{$project->id}/items/{$item->id}", [
            'media_ids' => [$first, $second],
        ])->assertOk();

        $row = collect(
            $this->getJson("/admin/design-projects/{$project->id}")->assertOk()->json('data.project.items')
        )->firstWhere('id', $item->id);

        $files = collect($row['files'])->keyBy('id');
        $this->assertSame(9101, $files[$first]['snapshot_file_id']);
        $this->assertSame('اول', $files[$first]['title']);
        $this->assertSame(9102, $files[$second]['snapshot_file_id']);
        $this->assertSame('دوم', $files[$second]['title']);
    }

    public function test_supplier_design_rejection_reopens_needs_file(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $project = DesignProject::firstOrFail();

        $item = $project->items()->firstOrFail();
        $item->update([
            'is_cloud' => true,
            'supplier_design_approved' => false,
        ]);

        $this->getJson("/admin/design-projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.parts.0.key', 'needs_file')
            ->assertJsonPath('data.project.parts.0.status', 'supplier_rejected')
            ->assertJsonPath('data.project.parts.0.done', false)
            ->assertJsonPath('data.project.parts.0.action.key', 'view');
    }

    public function test_brief_is_auto_approved_without_alternative_or_custom_design(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $project = DesignProject::firstOrFail();
        $this->assertNotNull($project->finalBrief?->approved_at);

        $this->getJson("/admin/design-projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.parts.3.key', 'final_brief')
            ->assertJsonPath('data.project.parts.3.status', 'design_approved')
            ->assertJsonPath('data.project.parts.3.done', true);
    }

    public function test_needs_file_first_touch_supply_vs_design(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $project = DesignProject::firstOrFail();
        $items = $project->items()->orderBy('id')->get();

        // Product file only → supply first.
        $items[0]->update(['is_cloud' => true, 'is_custom_print' => false, 'is_branding' => false]);

        // Custom design → design first.
        $items[1]->update(['is_cloud' => false, 'is_custom_print' => true]);

        $this->getJson("/admin/design-projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.parts.0.key', 'needs_file')
            ->assertJsonPath('data.project.parts.0.first_touch', 'supply')
            ->assertJsonPath('data.project.parts.1.key', 'custom_print')
            ->assertJsonPath('data.project.parts.1.first_touch', 'design');
    }

    public function test_operations_stage_syncs_from_supply_flag(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'finance_approved');
        $invoice->update(['status' => InvoiceStatus::Supply->value]);

        // supply_done alone -> production.
        $invoice->update(['supply_done' => true]);
        (new SyncInvoiceStageAction)->execute($invoice->fresh());
        $this->assertSame(InvoiceStatus::Production, $invoice->fresh()->status);

        // design_done is informational and does not change the status.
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

    public function test_cancellation_auto_cancels_before_buying_done_and_flags_after_buying_done(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'finance_approved');
        (new ScheduleProductionAction)->execute($invoice);

        $orders = SupplyOrder::where('invoice_id', $invoice->id)->orderBy('id')->get();
        $this->assertCount(2, $orders);

        $flagged = $orders->first();
        $autoCancelled = $orders->last();
        $this->completeBuying($flagged);

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'Cancel', 'is_active' => true]);
        $cancellationRequest = $this->postJson("/admin/pre-invoices/{$invoice->id}/cancel", [
            'rejection_reason_id' => $reason->id,
        ])->assertOk()->json('data.cancellation_request');

        $this->postJson("/admin/finance/pre-invoices/cancellation-requests/{$cancellationRequest['id']}/approve", [
            'cancellation_penalty' => 0,
        ])->assertOk();

        $this->assertSame(SupplyOrderStatus::Cancelled, $autoCancelled->fresh()->status);
        $this->assertTrue((bool) $flagged->fresh()->can_be_cancelled);
        $this->assertSame(SupplyOrderStatus::Ordered, $flagged->fresh()->status);

        $this->postJson("/admin/supply-orders/{$flagged->id}/cancel")->assertOk();

        $this->assertSame(SupplyOrderStatus::Cancelled, $flagged->fresh()->status);
        $this->assertFalse((bool) $flagged->fresh()->can_be_cancelled);
    }

    public function test_supply_order_cannot_progress_while_invoice_cancellation_is_pending_or_cancelled(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'finance_approved');
        (new ScheduleProductionAction)->execute($invoice);

        $order = SupplyOrder::where('invoice_id', $invoice->id)->firstOrFail();

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'Cancel', 'is_active' => true]);
        $request = $this->postJson("/admin/pre-invoices/{$invoice->id}/cancel", [
            'rejection_reason_id' => $reason->id,
        ])->assertOk()
            ->assertJsonPath('data.cancellation_request.status', 'pending')
            ->json('data.cancellation_request');

        // Pending finance approval: stage 1 and supplier accept are blocked.
        $this->postJson("/admin/supply-orders/{$order->id}/stages/buying", ['status' => 'done'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('invoice');

        $this->postJson("/admin/supply-orders/{$order->id}/accept")
            ->assertStatus(422)
            ->assertJsonValidationErrors('invoice');

        // After the invoice is cancelled, progress is still blocked.
        $this->postJson("/admin/finance/pre-invoices/cancellation-requests/{$request['id']}/approve", [
            'cancellation_penalty' => 0,
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/stages/buying", ['status' => 'done'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('invoice');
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

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'Cancel', 'is_active' => true]);
        $cancellationRequest = $this->postJson("/admin/pre-invoices/{$invoice->id}/cancel", [
            'rejection_reason_id' => $reason->id,
        ])->assertOk()->json('data.cancellation_request');

        $this->postJson("/admin/finance/pre-invoices/cancellation-requests/{$cancellationRequest['id']}/approve", ['cancellation_penalty' => 0])
            ->assertOk();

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

    public function test_partial_warehouse_receipt_keeps_order_open(): void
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
        $this->attachComponent($order, $product, 100);
        $this->completeBuying($order);
        $product->suppliers()->updateExistingPivot($supplier->id, ['used_capacity' => 100]);

        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk();

        // A partial receipt keeps the order open and releases only the received capacity.
        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 40,
            'accepted_quantity' => 40,
            'missing_quantity' => 60,
        ])->assertOk()->assertJsonPath('data.supply_order.status', 'ordered');

        $this->assertDatabaseHas('product_supplier', ['product_id' => $product->id, 'supplier_id' => $supplier->id, 'used_capacity' => 60]);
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
            'document_amount' => 1150000,
            'requested_amount' => 1100000,
            'payment_execution' => 'check',
            'check_beneficiary' => 'شرکت تست',
            'check_due_date' => '1405/02/12',
        ])->assertOk()
            ->assertJsonPath('data.supply_order.settlement_method', 'credit')
            ->assertJsonPath('data.supply_order.final_amount', 1100000)
            ->assertJsonPath('data.supply_order.document_amount', 1150000)
            ->assertJsonPath('data.supply_order.check_beneficiary', 'شرکت تست');

        $this->assertDatabaseHas('supply_orders', [
            'id' => $order->id,
            'document_amount' => 1150000,
        ]);

        $order->update(['requires_finance_approval' => false, 'finance_status' => 'approved']);

        $this->postJson("/admin/supply-orders/{$order->id}/stages/buying", ['status' => 'done'])
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages_progress.done', 1)
            ->assertJsonPath('data.supply_order.stages_progress.total', 5)
            ->assertJsonPath('data.supply_order.stages.0.key', 'buying')
            ->assertJsonPath('data.supply_order.stages.0.status', 'done');
    }

    public function test_delivery_date_requires_buying_done(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('GuardDeliver', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 10);

        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertStatus(422);
    }

    public function test_warehouse_approve_requires_promised_delivery_date(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('GuardWarehouse', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 10);
        $this->completeBuying($order);

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", ['status' => 'accepted'])
            ->assertStatus(422);

        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted',
            'delivered_quantity' => 10,
        ])->assertOk();
    }

    public function test_update_stage_cannot_skip(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('GuardSkip', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 10);

        $this->postJson("/admin/supply-orders/{$order->id}/stages/warehouse_delivery", ['status' => 'done'])
            ->assertStatus(422);
    }

    public function test_supplier_design_approval_requires_design_approval(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('GuardDesign', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $component = $this->attachComponent($order, $product, 10);
        $component->update([
            'is_custom_print' => true,
        ]);

        $this->postJson("/admin/supply-orders/{$order->id}/components/{$component->id}/design-approve", [
            'approved' => true,
        ])->assertStatus(422);
    }

    public function test_finance_approved_creates_design_snapshot(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');
        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $item = $invoice->items()->first();
        $snapshot = DesignSnapshot::where('invoice_item_id', $item->id)->firstOrFail();

        $this->assertSame(1, $snapshot->version);
        $this->assertTrue($snapshot->parts()->where('part', 'brief')->exists());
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
            ->assertJsonPath('data.supply_order.stages.0.status', 'in_progress');

        $paymentOrders = $this->postJson("/admin/finance/supply-order-payment-requests/{$requestId}/payment-orders", [
            'orders' => [
                ['amount' => 2000000, 'due_date' => JalaliDate::toJalaliDate(now()), 'method' => 'bank_transfer'],
            ],
        ])->assertOk()->json('data.payment_orders');

        $this->postJson("/admin/finance/supply-order-payment-orders/{$paymentOrders[0]['id']}/pay", [
            'method' => 'bank_transfer',
            'payment_date' => JalaliDate::toJalaliDate(now()),
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/payment-orders/{$paymentOrders[0]['id']}/approve")
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages.0.status', 'done');

        // Finance records the payment against the order.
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
        $this->completeBuying($order);

        $reason = RejectionReason::create(['context' => 'supply_order', 'title' => 'دلیل رد', 'is_active' => true]);

        $this->postJson("/admin/supply-orders/{$order->id}/stages/warehouse_delivery/reject", [
            'rejection_reason_id' => $reason->id,
            'notes' => 'توضیح',
        ])->assertOk()
            ->assertJsonPath('data.supply_order.rejections.0.stage_key', 'warehouse_delivery')
            ->assertJsonPath('data.supply_order.rejections.0.rejection_reason_title', 'دلیل رد');
    }

    public function test_delivery_date_records_promise_and_starts_stage(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('Del', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'expected_date' => now()->addDays(5)->toDateString(),
        ]);
        $this->attachComponent($order, $product, 10);
        $this->completeBuying($order);
        $product->suppliers()->updateExistingPivot($supplier->id, ['used_capacity' => 10]);

        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk()
            ->assertJsonPath('data.supply_order.promised_delivery_date', JalaliDate::toJalaliDate(now()))
            ->assertJsonPath('data.supply_order.stages.1.status', 'in_progress');
    }

    public function test_delay_records_dates_and_releases_capacity(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('Delay', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'expected_date' => now()->addDays(5)->toDateString(),
        ]);
        $this->attachComponent($order, $product, 10);
        $product->suppliers()->updateExistingPivot($supplier->id, ['used_capacity' => 10]);

        $reason = RejectionReason::create(['context' => 'supply_order', 'title' => 'تاخیر', 'is_active' => true]);

        $this->postJson("/admin/supply-orders/{$order->id}/delay", [
            'reason_id' => $reason->id,
            'description' => 'تاخیر در تولید',
            'announced_date' => JalaliDate::toJalaliDate(now()->addDays(10)),
        ])->assertOk()
            ->assertJsonPath('data.supply_order.delays.0.reason_title', 'تاخیر')
            ->assertJsonPath('data.supply_order.expected_date', JalaliDate::toJalaliDate(now()->addDays(10)));

        $this->assertDatabaseHas('product_supplier', ['product_id' => $product->id, 'supplier_id' => $supplier->id, 'used_capacity' => 0]);
    }

    public function test_overdue_blocks_delivery_date(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('Over', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'expected_date' => now()->subDay()->toDateString(),
            'is_overdue' => true,
        ]);
        $this->attachComponent($order, $product, 10);
        $this->completeBuying($order);

        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertStatus(422);
    }

    public function test_flag_overdue_command_marks_past_expected_date(): void
    {
        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('Flag', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'expected_date' => now()->subDay()->toDateString(),
        ]);

        $this->artisan('supply-orders:flag-overdue')->assertSuccessful();

        $this->assertTrue($order->fresh()->is_overdue);
    }

    public function test_warehouse_approval_with_issues_records_scraps_and_splits(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('Issues', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 100);
        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 100,
            'accepted_quantity' => 90,
            'missing_quantity' => 10,
        ])->assertOk()
            ->assertJsonPath('data.supply_order.warehouse_status', 'accepted_with_issues')
            ->assertJsonPath('data.supply_order.accepted_quantity', 90)
            ->assertJsonPath('data.supply_order.scraps.0.type', 'missing');

        // Only the accepted quantity is receipted; the scrap + buffer are recorded.
        $this->assertDatabaseHas('warehouse_stock', ['warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'on_hand' => 90]);
        $this->assertDatabaseHas('scraps', ['product_id' => $product->id, 'quantity' => 10, 'type' => 'missing']);
        $this->assertNotNull($order->fresh()->decide_after);

        // Split: the missing part becomes a new supply order.
        $this->postJson("/admin/supply-orders/{$order->id}/decide-issue", ['action' => 'split'])->assertOk();

        $this->assertSame(2, SupplyOrder::count());
    }

    public function test_warehouse_issue_auto_creates_pending_operation_decision(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('AutoDecision', 1.0);
        $supplier = $product->primarySupplier()->first();

        // Make the supplier systematic for the operation decision.
        SupplierQuote::where('product_id', $product->id)
            ->where('supplier_id', $supplier->id)
            ->update(['price_ttl' => now()->addDays(30)]);

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 25);
        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 15,
            'accepted_quantity' => 15,
        ])->assertOk();

        $this->assertDatabaseHas('operation_decisions', [
            'source_type' => SupplyOrder::class,
            'source_id' => $order->id,
            'delay_cause' => 'supply',
            'delayed_quantity' => 10,
            'decided_at' => null,
        ]);

        $this->getJson('/admin/operation-decisions?status=pending')
            ->assertOk()
            ->assertJsonPath('data.0.source_id', $order->id)
            ->assertJsonPath('data.0.status', 'pending');

        $this->makeProductionSlots();
        $slot = ProductionSlot::whereDate('date', '>=', now()->addDays(6)->toDateString())->firstOrFail();

        $this->postJson("/admin/supply-orders/{$order->id}/operation-decision", [
            'supply_decision' => 'same',
            'production_slot_id' => $slot->id,
        ])->assertOk()
            ->assertJsonPath('data.operation_decision.status', 'completed');

        $this->assertDatabaseMissing('operation_decisions', [
            'source_type' => SupplyOrder::class,
            'source_id' => $order->id,
            'decided_at' => null,
        ]);
    }

    public function test_same_supplier_complementary_order_is_free_and_skips_finance(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('FreeComplementary', 1.0);
        $supplier = $product->primarySupplier()->first();

        SupplierQuote::where('product_id', $product->id)
            ->where('supplier_id', $supplier->id)
            ->update(['price_ttl' => now()->addDays(30)]);

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'settlement_method' => 'credit',
            'document_amount' => 2500000,
            'requested_amount' => 2500000,
        ]);
        $this->attachComponent($order, $product, 25);
        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 15,
            'accepted_quantity' => 15,
        ])->assertOk();

        $this->makeProductionSlots();
        $slot = ProductionSlot::whereDate('date', '>=', now()->addDays(6)->toDateString())->firstOrFail();

        $this->postJson("/admin/supply-orders/{$order->id}/operation-decision", [
            'supply_decision' => 'same',
            'production_slot_id' => $slot->id,
        ])->assertOk();

        $complementary = SupplyOrder::query()
            ->where('parent_supply_order_id', $order->id)
            ->firstOrFail();

        $this->assertSame('complementary', $complementary->label());
        $this->assertTrue($complementary->isFree());
        $this->assertSame(0.0, (float) $complementary->document_amount);
        $this->assertSame(0.0, (float) $complementary->requested_amount);
        $this->assertFalse((bool) $complementary->requires_finance_approval);

        $this->getJson("/admin/supply-orders/{$complementary->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.label', 'complementary')
            ->assertJsonPath('data.supply_order.stages.4.state', 'done')
            ->assertJsonPath('data.supply_order.stages.3.state', 'done');
    }

    public function test_rejected_same_supplier_complementary_order_adjusts_parent_finance(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('RejectedComplementary', 1.0);
        $supplier = $product->primarySupplier()->first();

        SupplierQuote::where('product_id', $product->id)
            ->where('supplier_id', $supplier->id)
            ->update(['price_ttl' => now()->addDays(30)]);

        $parent = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'settlement_method' => 'credit',
            'document_amount' => 2500000,
            'requested_amount' => 2500000,
            'final_amount' => 2500000,
        ]);
        $this->attachComponent($parent, $product, 25);

        $request = $parent->requests()->create([
            'document_amount' => 2500000,
            'requested_amount' => 2500000,
            'system_amount' => 2500000,
            'approval_mode' => 'manual',
            'status' => SupplyOrderRequestStatus::Approved->value,
        ]);

        $request->paymentOrders()->create([
            'supply_order_id' => $parent->id,
            'amount' => 2500000,
            'status' => 'paid',
            'method' => 'cash',
            'due_date' => now()->toDateString(),
        ]);

        $complementary = SupplyOrder::create([
            'parent_supply_order_id' => $parent->id,
            'is_delayed' => true,
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'settlement_method' => 'cash',
            'requires_finance_approval' => false,
            'net_total' => 0,
            'tax_amount' => 0,
            'final_amount' => 0,
            'document_amount' => 0,
            'requested_amount' => 0,
            'missing_quantity' => 10,
        ]);
        $this->attachComponent($complementary, $product, 10);

        (new AdjustRejectedComplementaryOrderFinanceAction)->execute($complementary, auth('admin-api')->id());

        $parent->refresh();

        $this->assertSame(1500000.0, (float) $parent->requested_amount);
        $this->assertSame(1500000.0, (float) $parent->document_amount);

        $this->assertDatabaseHas('supplier_credits', [
            'supplier_id' => $supplier->id,
            'source_supply_order_id' => $complementary->id,
            'amount' => 1000000,
            'remaining_amount' => 1000000,
            'status' => 'open',
        ]);
    }

    public function test_operation_decision_rejects_slot_before_material_ready_date(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('SlotDate', 1.0);
        $supplier = $product->primarySupplier()->first();

        SupplierQuote::where('product_id', $product->id)
            ->where('supplier_id', $supplier->id)
            ->update(['price_ttl' => now()->addDays(30)]);

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 25);
        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 15,
            'accepted_quantity' => 15,
        ])->assertOk();

        $this->makeProductionSlots();

        // Lead time is 5 days + 1 buffer day, so the earliest slot is today + 6.
        $tooEarly = ProductionSlot::where('date', now()->addDay()->toDateString())->firstOrFail();

        $this->postJson("/admin/supply-orders/{$order->id}/operation-decision", [
            'supply_decision' => 'same',
            'production_slot_id' => $tooEarly->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('production_slot_id');
    }

    public function test_operation_decision_rejects_supplier_with_insufficient_capacity(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('Cap', 1.0);
        $supplier = $product->primarySupplier()->first();

        SupplierQuote::where('product_id', $product->id)
            ->where('supplier_id', $supplier->id)
            ->update(['price_ttl' => now()->addDays(30)]);

        // The supplier can only hold 5 units; the order already holds 25.
        $product->suppliers()->updateExistingPivot($supplier->id, [
            'max_capacity' => 5,
            'used_capacity' => 25,
        ]);

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 25);
        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 15,
            'accepted_quantity' => 15,
        ])->assertOk();

        $this->makeProductionSlots();
        $slot = ProductionSlot::whereDate('date', '>=', now()->addDays(6)->toDateString())->firstOrFail();

        $this->postJson("/admin/supply-orders/{$order->id}/operation-decision", [
            'supply_decision' => 'same',
            'production_slot_id' => $slot->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('supplier_id');
    }

    public function test_systematic_suppliers_endpoint_returns_only_systematic_quotes(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeVariation('Systematic', 1.0);
        $supplier = $product->primarySupplier()->first();

        // The helper quote has no price_ttl, so it is not systematic yet.
        $this->getJson("/admin/products/{$product->id}/systematic-suppliers")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        SupplierQuote::where('product_id', $product->id)
            ->where('supplier_id', $supplier->id)
            ->update(['price_ttl' => now()->addDays(30)]);

        $this->getJson("/admin/products/{$product->id}/systematic-suppliers")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.supplier_id', $supplier->id)
            ->assertJsonPath('data.0.normal_days', 5);
    }

    public function test_warehouse_rejection_waits_to_decide(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('Reject', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 10);
        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'rejected',
            'delivered_quantity' => 10,
        ])->assertOk()
            ->assertJsonPath('data.supply_order.warehouse_status', 'rejected');

        $this->assertNotNull($order->fresh()->decide_after);
        $this->assertDatabaseCount('warehouse_stock', 0);
    }

    public function test_supply_orders_can_be_filtered_by_warehouse_approval_queue(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('Queue', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'expected_date' => now()->addDays(5)->toDateString(),
        ]);
        $this->attachComponent($order, $product, 10);
        $this->completeBuying($order);

        // Not in the queue before the supplier announces a date.
        $this->getJson('/admin/supply-orders?awaiting_warehouse_approval=1')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk();

        $this->getJson('/admin/supply-orders?awaiting_warehouse_approval=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('meta.metrics.awaiting_warehouse_approval', 1);

        $this->getJson('/admin/supply-orders?stage=warehouse_approval&stage_status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted',
            'delivered_quantity' => 10,
        ])->assertOk();

        $this->getJson('/admin/supply-orders?awaiting_warehouse_approval=1')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_manual_ceiling_is_the_full_slot(): void
    {
        $slot = ProductionSlot::create([
            'date' => now()->toDateString(),
            'shift' => 1,
            'headcount' => 10,
            'status' => 'open',
            'total_capacity' => 4800,
            'critical_capacity' => 1440,
            'consumed_capacity' => 0,
        ]);

        $this->assertSame(4800, $slot->manualCeiling());
        $this->assertSame(3360, $slot->autoCeiling());
    }

    public function test_operation_can_use_the_full_critical_reserve(): void
    {
        $bundle = $this->makeBundle();
        $invoice = $this->makeInvoice($bundle, 25);
        $item = $invoice->items()->firstOrFail();

        $first = ProductionSlot::create([
            'date' => now()->toDateString(),
            'shift' => 1,
            'headcount' => 1,
            'status' => 'open',
            'total_capacity' => 480,
            'critical_capacity' => 144,
            'consumed_capacity' => 336,
        ]);

        ProductionBatch::create([
            'production_slot_id' => $first->id,
            'invoice_item_id' => $item->id,
            'quantity' => 21,
            'capacity_minutes' => 336,
            'source' => ProductionBatchSource::Auto->value,
            'status' => ProductionBatchStatus::WaitingForWarehouseReceipt->value,
        ]);

        $this->assertSame(144, $first->operationAvailableCapacity());

        $second = ProductionSlot::create([
            'date' => now()->toDateString(),
            'shift' => 2,
            'headcount' => 1,
            'status' => 'open',
            'total_capacity' => 480,
            'critical_capacity' => 144,
            'consumed_capacity' => 64,
        ]);

        ProductionBatch::create([
            'production_slot_id' => $second->id,
            'invoice_item_id' => $item->id,
            'quantity' => 4,
            'capacity_minutes' => 64,
            'source' => ProductionBatchSource::Auto->value,
            'status' => ProductionBatchStatus::WaitingForWarehouseReceipt->value,
        ]);

        $this->assertSame(416, $second->operationAvailableCapacity());
    }

    public function test_operation_shifts_include_the_second_shift_and_safety_reserve_on_the_same_date(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('ShiftList', 1.0);
        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Shift List Bundle',
            'bundle_type' => 'odm',
            'minimum_order_quantity' => 1,
            'bom' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ]);
        $bundle->update(['assemble_time' => 16]);

        $invoice = $this->makeInvoice($bundle, 25);
        $item = $invoice->items()->firstOrFail();
        $component = $item->components()->firstOrFail();
        $supplier = $component->product->primarySupplier()->firstOrFail();

        SupplierQuote::where('product_id', $component->product_id)
            ->where('supplier_id', $supplier->id)
            ->update(['price_ttl' => now()->addDays(30)]);

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => Warehouse::first()->id,
            'invoice_id' => $invoice->id,
            'invoice_item_component_id' => $component->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $component->update(['supply_order_id' => $order->id]);

        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();
        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 25,
            'accepted_quantity' => 25,
        ])->assertOk();

        $date = now()->addDays(6)->toDateString();
        $first = ProductionSlot::create([
            'date' => $date,
            'shift' => 1,
            'headcount' => 1,
            'status' => 'open',
            'total_capacity' => 480,
            'critical_capacity' => 144,
            'consumed_capacity' => 336,
        ]);
        $second = ProductionSlot::create([
            'date' => $date,
            'shift' => 2,
            'headcount' => 1,
            'status' => 'open',
            'total_capacity' => 480,
            'critical_capacity' => 144,
            'consumed_capacity' => 64,
        ]);

        foreach ([[$first, 21, 336], [$second, 4, 64]] as [$slot, $quantity, $minutes]) {
            ProductionBatch::create([
                'production_slot_id' => $slot->id,
                'invoice_item_id' => $item->id,
                'quantity' => $quantity,
                'capacity_minutes' => $minutes,
                'source' => ProductionBatchSource::Auto->value,
                'status' => ProductionBatchStatus::WaitingForWarehouseReceipt->value,
            ]);
        }

        $response = $this->getJson("/admin/supply-orders/{$order->id}/operation-shifts?supply_decision=same")
            ->assertOk();

        $row = collect($response->json('data.dates'))
            ->firstWhere('date', JalaliDate::toJalaliDate(now()->addDays(6)));

        $this->assertNotNull($row);
        $this->assertCount(2, $row['shifts']);
        $this->assertSame(144, $row['shifts'][0]['available_capacity']);
        $this->assertSame(416, $row['shifts'][1]['available_capacity']);
    }

    public function test_operation_shifts_release_outstanding_shortfall_and_expose_operation_capacity(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('LegacyRelease', 1.0);
        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Legacy Release Bundle',
            'bundle_type' => 'odm',
            'minimum_order_quantity' => 1,
            'bom' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ]);
        $bundle->update(['assemble_time' => 16]);

        $invoice = $this->makeInvoice($bundle, 25);
        $item = $invoice->items()->firstOrFail();
        $component = $item->components()->firstOrFail();
        $supplier = $component->product->primarySupplier()->firstOrFail();

        SupplierQuote::where('product_id', $component->product_id)
            ->where('supplier_id', $supplier->id)
            ->update(['price_ttl' => now()->addDays(30)]);

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => Warehouse::first()->id,
            'invoice_id' => $invoice->id,
            'invoice_item_component_id' => $component->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'warehouse_status' => 'accepted_with_issues',
            'accepted_quantity' => 20,
            'missing_quantity' => 5,
            'damaged_quantity' => 0,
        ]);
        $component->update([
            'supply_order_id' => $order->id,
            'ordered_quantity' => 25,
            'delivered_quantity' => 20,
        ]);
        $this->completeBuying($order);

        $date = now()->addDays(6)->toDateString();
        $first = ProductionSlot::create([
            'date' => $date,
            'shift' => 1,
            'headcount' => 1,
            'status' => 'open',
            'total_capacity' => 480,
            'critical_capacity' => 144,
            'consumed_capacity' => 336,
        ]);
        $second = ProductionSlot::create([
            'date' => $date,
            'shift' => 2,
            'headcount' => 1,
            'status' => 'open',
            'total_capacity' => 480,
            'critical_capacity' => 144,
            'consumed_capacity' => 64,
        ]);

        foreach ([[$first, 21, 336], [$second, 4, 64]] as [$slot, $quantity, $minutes]) {
            ProductionBatch::create([
                'production_slot_id' => $slot->id,
                'invoice_item_id' => $item->id,
                'quantity' => $quantity,
                'capacity_minutes' => $minutes,
                'source' => ProductionBatchSource::Auto->value,
                'status' => ProductionBatchStatus::WaitingForWarehouseReceipt->value,
            ]);
        }

        $response = $this->getJson("/admin/supply-orders/{$order->id}/operation-shifts?supply_decision=same")
            ->assertOk();

        $row = collect($response->json('data.dates'))
            ->firstWhere('date', JalaliDate::toJalaliDate(now()->addDays(6)));

        $this->assertNotNull($row);
        $this->assertCount(2, $row['shifts']);
        $this->assertSame(320, $row['shifts'][0]['auto_consumed_capacity']);
        $this->assertSame(160, $row['shifts'][0]['operation_available_capacity']);
        $this->assertSame(0, $row['shifts'][1]['auto_consumed_capacity']);
        $this->assertSame(480, $row['shifts'][1]['operation_available_capacity']);
    }

    public function test_operation_decision_can_use_a_released_original_slot_before_material_ready(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('OriginalSlot', 1.0);
        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Original Slot Bundle',
            'bundle_type' => 'odm',
            'minimum_order_quantity' => 1,
            'bom' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ]);
        $bundle->update(['assemble_time' => 16]);
        $this->makeProductionSlots(days: 10, headcount: 1);

        $invoice = $this->makeInvoice($bundle, 25);
        (new ScheduleProductionAction)->execute($invoice);

        $invoice->load('items.components.supplyOrder');
        $component = $invoice->items->first()->components->first();
        $order = $component->supplyOrder;

        SupplierQuote::where('product_id', $component->product_id)
            ->where('supplier_id', $order->supplier_id)
            ->update(['price_ttl' => now()->addDays(30)]);

        $originalSecondSlot = ProductionSlot::where('date', now()->toDateString())
            ->where('shift', 2)
            ->firstOrFail();

        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();
        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 20,
            'accepted_quantity' => 20,
        ])->assertOk();

        // The original date is before material ready + buffer, but its released
        // slots are still returned for the operation team.
        $response = $this->getJson("/admin/supply-orders/{$order->id}/operation-shifts?supply_decision=same")
            ->assertOk();

        $row = collect($response->json('data.dates'))
            ->firstWhere('date', JalaliDate::toJalaliDate(now()));

        $this->assertNotNull($row);
        $this->assertTrue(collect($row['shifts'])->contains('is_original_slot', true));

        $this->postJson("/admin/supply-orders/{$order->id}/operation-decision", [
            'supply_decision' => 'same',
            'production_slot_id' => $originalSecondSlot->id,
        ])->assertOk();

        $delayed = $invoice->productionBatches()->where('is_delayed', true)->firstOrFail();
        $this->assertSame(5, (int) $delayed->quantity);
        $this->assertSame($originalSecondSlot->id, (int) $delayed->production_slot_id);
    }

    public function test_operation_decision_updates_order_delivery_date_and_notifies_negotiator_and_super_negotiator(): void
    {
        app(NotificationSettings::class)->update('supply_order_delivery_date_changed', true);

        $actor = $this->makeAdmin();
        $this->actingAs($actor, 'admin-api');

        $negotiator = $this->makeDesignAdmin(['sales.leads.negotiate']);
        $superNegotiator = $this->makeDesignAdmin(['sales.leads.super-negotiator']);

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('DateChange', 1.0);
        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Date Change Bundle',
            'bundle_type' => 'odm',
            'minimum_order_quantity' => 1,
            'bom' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ]);
        $bundle->update(['assemble_time' => 16]);
        $this->makeProductionSlots(days: 15, headcount: 1);

        $invoice = $this->makeInvoice($bundle, 25);
        $invoice->lead->update(['admin_id' => $negotiator->id]);
        (new ScheduleProductionAction)->execute($invoice);

        $invoice->load('items.components.supplyOrder');
        $component = $invoice->items->first()->components->first();
        $order = $component->supplyOrder;

        SupplierQuote::where('product_id', $component->product_id)
            ->where('supplier_id', $order->supplier_id)
            ->update(['price_ttl' => now()->addDays(30)]);

        $shiftDate = now()->addDays(8)->toDateString();
        $slot = ProductionSlot::whereDate('date', $shiftDate)->where('shift', 1)->firstOrFail();

        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();
        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 20,
            'accepted_quantity' => 20,
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/operation-decision", [
            'supply_decision' => 'same',
            'production_slot_id' => $slot->id,
        ])->assertOk();

        $complementary = SupplyOrder::query()
            ->where('parent_supply_order_id', $order->id)
            ->firstOrFail();

        // max(supply lead time = today + 5, shift date = today + 8) + buffer 1.
        $expectedDeliveryDate = now()->addDays(9)->toDateString();

        $this->assertSame($expectedDeliveryDate, $complementary->expected_date?->toDateString());
        $this->assertSame($expectedDeliveryDate, $order->fresh()->expected_date?->toDateString());

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $negotiator->id,
            'notifiable_type' => Admin::class,
            'type' => SupplyOrderDeliveryDateChangedNotification::class,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $superNegotiator->id,
            'notifiable_type' => Admin::class,
            'type' => SupplyOrderDeliveryDateChangedNotification::class,
        ]);
    }

    public function test_operation_decision_auto_splits_across_shifts_when_one_shift_cannot_fit(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('AutoSplit', 1.0);
        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Auto Split Bundle',
            'bundle_type' => 'odm',
            'minimum_order_quantity' => 1,
            'bom' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ]);
        $bundle->update(['assemble_time' => 16]);
        $this->makeProductionSlots(days: 10, headcount: 1);

        $invoice = $this->makeInvoice($bundle, 25);
        (new ScheduleProductionAction)->execute($invoice);

        $invoice->load('items.components.supplyOrder');
        $component = $invoice->items->first()->components->first();
        $order = $component->supplyOrder;

        SupplierQuote::where('product_id', $component->product_id)
            ->where('supplier_id', $order->supplier_id)
            ->update(['price_ttl' => now()->addDays(30)]);

        $date = now()->addDays(20)->toDateString();
        $first = ProductionSlot::create([
            'date' => $date,
            'shift' => 1,
            'headcount' => 1,
            'status' => 'open',
            'total_capacity' => 160,
            'critical_capacity' => 48,
            'consumed_capacity' => 0,
        ]);
        $second = ProductionSlot::create([
            'date' => $date,
            'shift' => 2,
            'headcount' => 1,
            'status' => 'open',
            'total_capacity' => 480,
            'critical_capacity' => 144,
            'consumed_capacity' => 0,
        ]);

        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();
        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 5,
            'accepted_quantity' => 5,
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/operation-decision", [
            'supply_decision' => 'same',
            'production_slot_id' => $first->id,
        ])->assertOk()
            ->assertJsonCount(2, 'data.operation_decision.delayed_batches');

        $batches = $invoice->productionBatches()
            ->where('is_delayed', true)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $batches);
        $this->assertSame(10, (int) $batches[0]->quantity);
        $this->assertSame($first->id, (int) $batches[0]->production_slot_id);
        $this->assertSame(10, (int) $batches[1]->quantity);
        $this->assertSame($second->id, (int) $batches[1]->production_slot_id);
    }

    public function test_operation_decision_auto_split_fails_when_total_capacity_is_insufficient(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('AutoSplitFail', 1.0);
        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Auto Split Fail Bundle',
            'bundle_type' => 'odm',
            'minimum_order_quantity' => 1,
            'bom' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ]);
        $bundle->update(['assemble_time' => 16]);
        $this->makeProductionSlots(days: 10, headcount: 1);

        $invoice = $this->makeInvoice($bundle, 25);
        (new ScheduleProductionAction)->execute($invoice);

        $invoice->load('items.components.supplyOrder');
        $component = $invoice->items->first()->components->first();
        $order = $component->supplyOrder;

        SupplierQuote::where('product_id', $component->product_id)
            ->where('supplier_id', $order->supplier_id)
            ->update(['price_ttl' => now()->addDays(30)]);

        $date = now()->addDays(20)->toDateString();
        $first = ProductionSlot::create([
            'date' => $date,
            'shift' => 1,
            'headcount' => 1,
            'status' => 'open',
            'total_capacity' => 160,
            'critical_capacity' => 48,
            'consumed_capacity' => 0,
        ]);
        ProductionSlot::create([
            'date' => $date,
            'shift' => 2,
            'headcount' => 1,
            'status' => 'open',
            'total_capacity' => 160,
            'critical_capacity' => 48,
            'consumed_capacity' => 0,
        ]);

        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();
        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'rejected',
            'delivered_quantity' => 0,
            'accepted_quantity' => 0,
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/operation-decision", [
            'supply_decision' => 'same',
            'production_slot_id' => $first->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('production_slot_id');
    }

    public function test_warehouse_shortfall_releases_production_capacity_lifo(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('Shortfall', 1.0);
        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Shortfall Bundle',
            'bundle_type' => 'odm',
            'minimum_order_quantity' => 1,
            'bom' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ]);
        $bundle->update(['assemble_time' => 16]);
        $this->makeProductionSlots(days: 10, headcount: 1);

        $invoice = $this->makeInvoice($bundle, 25);
        (new ScheduleProductionAction)->execute($invoice);

        $invoice->load('items.components.supplyOrder');
        $component = $invoice->items->first()->components->first();
        $order = $component->supplyOrder;

        SupplierQuote::where('product_id', $component->product_id)
            ->where('supplier_id', $order->supplier_id)
            ->update(['price_ttl' => now()->addDays(30)]);

        $batches = $invoice->productionBatches()
            ->where('source', ProductionBatchSource::Auto->value)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $batches);
        $this->assertSame(21, (int) $batches[0]->quantity);
        $this->assertSame(4, (int) $batches[1]->quantity);

        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();

        // 20/25 received: 5 missing -> release 5 units LIFO (4 + 1).
        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 20,
            'accepted_quantity' => 20,
        ])->assertOk();

        $batches = $invoice->productionBatches()
            ->where('source', ProductionBatchSource::Auto->value)
            ->orderBy('id')
            ->get();

        $this->assertSame(20, (int) $batches[0]->quantity);
        $this->assertSame(0, (int) $batches[1]->quantity);
        $this->assertSame(ProductionBatchStatus::Stopped, $batches[1]->status);
        $this->assertSame(320, (int) $batches[0]->slot->consumed_capacity);
        $this->assertSame(0, (int) $batches[1]->slot->consumed_capacity);

        // The decision only reserves the released units on the chosen shift.
        $slot = ProductionSlot::where('date', '>=', now()->addDays(6)->toDateString())->firstOrFail();

        $this->postJson("/admin/supply-orders/{$order->id}/operation-decision", [
            'supply_decision' => 'same',
            'production_slot_id' => $slot->id,
        ])->assertOk();

        $delayed = $invoice->productionBatches()->where('is_delayed', true)->firstOrFail();
        $this->assertSame(5, (int) $delayed->quantity);
        $this->assertSame($slot->id, (int) $delayed->production_slot_id);
        $this->assertSame(80, (int) $delayed->capacity_minutes);
    }

    public function test_warehouse_approves_batch_items_and_creates_scrap_request(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 50);
        (new ScheduleProductionAction)->execute($invoice);

        // Receive every supply order first: the batch cannot be approved before
        // its items are actually in the warehouse and reserved for the invoice.
        foreach (SupplyOrder::where('invoice_id', $invoice->id)->get() as $order) {
            $this->completeBuying($order);
            $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
                'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
                'deliverer_name' => 'علی',
            ])->assertOk();
            $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
                'status' => 'accepted',
                'delivered_quantity' => $order->component->ordered_quantity,
            ])->assertOk();
        }

        $batch = ProductionBatch::firstOrFail();
        $item = $batch->items()->firstOrFail();

        $this->postJson("/admin/production-batches/{$batch->id}/approve-items", [
            'items' => [
                ['product_id' => $item->product_id, 'missing_quantity' => 20],
            ],
        ])->assertOk()
            ->assertJsonPath('data.batch.status', 'waiting_for_production_line');

        $this->assertDatabaseHas('scraps', [
            'product_id' => $item->product_id,
            'type' => 'missing',
            'location' => 'warehouse_receipt',
        ]);
        $this->assertDatabaseCount('production_scrap_requests', 1);
        $this->assertSame(ProductionBatchStatus::WaitingForProductionLine, $batch->fresh()->status);
        // Split immediately: the delayed batch is created at the control.
        $this->assertSame(2, ProductionBatch::count());
    }

    public function test_batch_barcodes_pdf_available_from_waiting_for_start(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 5);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();

        // Blocked while still waiting for warehouse receipt.
        $this->getJson("/admin/production-batches/{$batch->id}/barcodes")->assertStatus(409);

        $batch->update(['status' => ProductionBatchStatus::WaitingForStart->value]);

        $this->get("/admin/production-batches/{$batch->id}/barcodes")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_batch_must_be_started_before_units_and_completion(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 1);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();

        $unit = $batch->units()->firstOrFail();

        $this->postJson("/admin/production-units/{$unit->id}/status", ['status' => 'assembled'])
            ->assertStatus(422);
        $this->postJson("/admin/production-batches/{$batch->id}/complete")
            ->assertStatus(422);

        $this->postJson("/admin/production-batches/{$batch->id}/start")
            ->assertOk()
            ->assertJsonPath('data.batch.status', 'started');

        $this->postJson("/admin/production-units/{$unit->id}/status", ['status' => 'assembled'])->assertOk();
    }

    public function test_running_batch_elapsed_seconds_counts_from_start(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 1);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();
        $this->postJson("/admin/production-batches/{$batch->id}/start")->assertOk();

        $batch->update(['started_at' => now()->subMinutes(5)]);

        $this->getJson("/admin/production-batches/{$batch->id}")
            ->assertOk()
            ->assertJsonPath('data.batch.elapsed_seconds', fn ($value) => is_int($value) && $value >= 300);
    }

    public function test_scrap_location_is_recorded(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 3);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();
        $this->postJson("/admin/production-batches/{$batch->id}/start")->assertOk();

        $productId = $batch->items()->firstOrFail()->product_id;

        $this->postJson("/admin/production-batches/{$batch->id}/scrap", [
            'product_id' => $productId,
            'quantity' => 1,
            'type' => 'missing',
        ])->assertOk();

        $this->assertDatabaseHas('scraps', [
            'product_id' => $productId,
            'location' => 'production_line',
        ]);
    }

    public function test_production_monitoring_returns_shift_summary_lines_and_current_order(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 5);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();
        $this->postJson("/admin/production-batches/{$batch->id}/start")->assertOk();

        $unit = $batch->units()->firstOrFail();
        $this->postJson("/admin/production-units/{$unit->id}/status", ['status' => 'assembled'])->assertOk();

        $slot = $batch->fresh('slot')->slot;
        $date = JalaliDate::toJalaliDate($slot->date);

        $this->getJson("/admin/production/monitoring?date={$date}&shift={$slot->shift->value}")
            ->assertOk()
            ->assertJsonPath('data.shift.id', $slot->id)
            ->assertJsonPath('data.summary.active_headcount', 10)
            ->assertJsonPath('data.summary.planned_products', 5)
            ->assertJsonPath('data.summary.useful_work_minutes', 4800)
            ->assertJsonPath('data.summary.reserved_work_minutes', 150)
            ->assertJsonPath('data.lines.0.production_line', 1)
            ->assertJsonPath('data.lines.0.batches.0.id', $batch->id)
            ->assertJsonPath('data.lines.0.batches.0.display_status', 'started')
            ->assertJsonPath('data.lines.0.batches.0.assembled_quantity', 1)
            ->assertJsonPath('data.lines.0.batches.0.healthy_quantity', 0)
            ->assertJsonPath('data.lines.0.batches.0.qc.target', 5)
            ->assertJsonPath('data.lines.0.batches.0.qc.scanned', 0)
            ->assertJsonPath('data.current_order.id', $batch->id)
            ->assertJsonPath('data.current_order.production_line', 1);

        $this->getJson("/admin/production/monitoring?date={$date}&shift={$slot->shift->value}&production_line=1")
            ->assertOk()
            ->assertJsonPath('data.selected_line', 1)
            ->assertJsonCount(1, 'data.lines')
            ->assertJsonPath('data.lines.0.production_line', 1);
    }

    public function test_monitoring_can_switch_between_shifts(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 2);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $slot1 = $batch->slot;
        $slot2 = ProductionSlot::where('date', $slot1->date->toDateString())
            ->where('shift', 2)
            ->firstOrFail();

        $batch->update([
            'production_slot_id' => $slot2->id,
            'production_line' => 1,
            'status' => ProductionBatchStatus::Started->value,
            'started_at' => now(),
        ]);

        $date = JalaliDate::toJalaliDate($slot1->date);

        $this->getJson("/admin/production/monitoring?date={$date}&shift=1")
            ->assertOk()
            ->assertJsonPath('data.shift.id', $slot1->id)
            ->assertJsonCount(0, 'data.lines.0.batches');

        $this->getJson("/admin/production/monitoring?date={$date}&shift=2")
            ->assertOk()
            ->assertJsonPath('data.shift.id', $slot2->id)
            ->assertJsonPath('data.lines.0.batches.0.id', $batch->id);
    }

    public function test_monitoring_can_select_a_started_slot_and_lists_started_slots(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 2);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $slot1 = $batch->slot;
        $slot2 = ProductionSlot::where('date', $slot1->date->toDateString())
            ->where('shift', 2)
            ->firstOrFail();

        $batch->update([
            'production_slot_id' => $slot2->id,
            'production_line' => 1,
            'status' => ProductionBatchStatus::Started->value,
            'started_at' => now(),
        ]);

        $this->getJson("/admin/production/monitoring?slot_id={$slot2->id}")
            ->assertOk()
            ->assertJsonPath('data.shift.id', $slot2->id)
            ->assertJsonPath('data.lines.0.batches.0.id', $batch->id)
            ->assertJsonPath('data.started_slots.0.id', $slot2->id)
            ->assertJsonPath('data.started_slots.0.batches_count', 1);
    }

    public function test_monitoring_event_feed_includes_scrap_requests(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 3);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();
        $this->postJson("/admin/production-batches/{$batch->id}/start")->assertOk();

        $productId = $batch->items()->firstOrFail()->product_id;

        $this->postJson("/admin/production-batches/{$batch->id}/scrap", [
            'product_id' => $productId,
            'quantity' => 1,
            'type' => 'missing',
            'reason' => 'کمبود قطعه',
        ])->assertOk();

        $slot = $batch->fresh('slot')->slot;
        $date = JalaliDate::toJalaliDate($slot->date);

        $this->getJson("/admin/production/monitoring?date={$date}&shift={$slot->shift->value}")
            ->assertOk()
            ->assertJsonPath('data.events.0.type', 'scrap_request')
            ->assertJsonPath('data.events.0.reason', 'کمبود قطعه')
            ->assertJsonPath('data.events.0.quantity', 1);
    }

    public function test_monitoring_marks_completed_batch_as_delivered_when_handoff_recorded(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 3);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();

        $batch->update([
            'status' => ProductionBatchStatus::Completed->value,
            'started_at' => now()->subMinutes(10),
            'completed_at' => now(),
        ]);

        $slot = $batch->fresh('slot')->slot;
        $date = JalaliDate::toJalaliDate($slot->date);

        $this->getJson("/admin/production/monitoring?date={$date}&shift={$slot->shift->value}")
            ->assertOk()
            ->assertJsonPath('data.lines.0.batches.0.display_status', 'completed');

        $batch->update(['delivered_to_delivery_at' => now()]);

        $this->getJson("/admin/production/monitoring?date={$date}&shift={$slot->shift->value}")
            ->assertOk()
            ->assertJsonPath('data.lines.0.batches.0.display_status', 'delivered');
    }

    public function test_monitoring_returns_null_shift_when_no_slot_exists(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $date = JalaliDate::toJalaliDate(now()->addYears(2));

        $this->getJson("/admin/production/monitoring?date={$date}&shift=1")
            ->assertOk()
            ->assertJsonPath('data.shift', null)
            ->assertJsonPath('data.summary', null)
            ->assertJsonCount(6, 'data.lines')
            ->assertJsonPath('data.current_order', null);
    }

    public function test_qc_scan_marks_assembled_unit_and_is_idempotent(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 2);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();
        $this->postJson("/admin/production-batches/{$batch->id}/start")->assertOk();

        $unit = $batch->units()->orderBy('id')->firstOrFail();
        $this->postJson("/admin/production-units/{$unit->id}/status", ['status' => 'assembled'])->assertOk();

        $barcode = $unit->assemble_barcode;

        $response = $this->postJson("/admin/production-batches/{$batch->id}/qc-scan", ['barcode' => $barcode])
            ->assertOk()
            ->assertJsonPath('data.already_scanned', false)
            ->assertJsonPath('data.unit.status', 'qc_passed')
            ->assertJsonPath('data.qc.target', 2)
            ->assertJsonPath('data.qc.scanned', 1)
            ->assertJsonPath('data.qc.remaining', 1)
            ->assertJsonPath('data.qc.progress_percent', 50);

        $this->assertNotNull($response->json('data.unit.qc_passed_at'));

        $this->assertDatabaseHas('production_units', [
            'id' => $unit->id,
            'status' => 'qc_passed',
            'qc_passed_by' => $admin->id,
        ]);

        $this->postJson("/admin/production-batches/{$batch->id}/qc-scan", ['barcode' => $barcode])
            ->assertOk()
            ->assertJsonPath('data.already_scanned', true)
            ->assertJsonPath('data.qc.scanned', 1);
    }

    public function test_qc_scan_rejects_units_that_are_not_assembled_or_not_in_batch(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 2);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $unit = $batch->units()->firstOrFail();

        $this->postJson("/admin/production-batches/{$batch->id}/qc-scan", ['barcode' => $unit->assemble_barcode])
            ->assertStatus(422)
            ->assertJsonValidationErrors('barcode');

        $this->postJson("/admin/production-batches/{$batch->id}/qc-scan", ['barcode' => 'NOT-A-REAL-BARCODE'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('barcode');
    }

    public function test_qc_scan_requires_manual_batch_completion_and_delivery_handoff(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 1, 'production');
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();
        $this->postJson("/admin/production-batches/{$batch->id}/start")->assertOk();

        $unit = $batch->units()->firstOrFail();
        $this->postJson("/admin/production-units/{$unit->id}/status", ['status' => 'assembled'])->assertOk();

        $this->postJson("/admin/production-batches/{$batch->id}/qc-scan", ['barcode' => $unit->assemble_barcode])
            ->assertOk()
            ->assertJsonPath('data.qc.is_complete', true)
            ->assertJsonPath('data.batch.status', 'started');

        $this->assertNull($batch->fresh()->completed_at);

        $this->postJson("/admin/production-batches/{$batch->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.batch.status', 'completed')
            ->assertJsonPath('data.batch.completed_by.id', $admin->id);

        $this->assertNotNull($batch->fresh()->completed_at);

        $this->postJson("/admin/production-batches/{$batch->id}/send-to-delivery")
            ->assertOk()
            ->assertJsonPath('data.batch.delivery_status', 'delivered')
            ->assertJsonPath('data.batch.delivered_to_delivery_by.id', $admin->id)
            ->assertJsonPath('data.batch.elapsed_seconds', fn ($value) => is_int($value) && $value >= 0)
            ->assertJsonPath('data.batch.started_at', fn ($value) => is_string($value) && preg_match('/^\d{4}\/\d{2}\/\d{2} \d{2}:\d{2}$/', $value) === 1);

        $this->assertNotNull($batch->fresh()->delivered_to_delivery_at);
        $this->assertSame('ready_for_delivery', $invoice->fresh()->status->value);

        $this->getJson("/admin/production/finalized-batches?invoice_id={$invoice->id}")
            ->assertOk()
            ->assertJsonPath('data.0.id', $batch->id)
            ->assertJsonPath('data.0.healthy_quantity', 1)
            ->assertJsonPath('data.0.stop_count', 0)
            ->assertJsonPath('data.0.delivery_status', 'delivered')
            ->assertJsonPath('data.0.elapsed_seconds', fn ($value) => is_int($value) && $value >= 0)
            ->assertJsonPath('data.0.started_at', fn ($value) => is_string($value) && preg_match('/^\d{4}\/\d{2}\/\d{2} \d{2}:\d{2}$/', $value) === 1);
    }

    public function test_temp_qc_scan_all_marks_every_unit_as_qc_passed(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 3, 'production');
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();
        $this->postJson("/admin/production-batches/{$batch->id}/start")->assertOk();

        $this->postJson("/admin/production-batches/{$batch->id}/qc-scan-all")
            ->assertOk()
            ->assertJsonPath('data.qc.is_complete', true)
            ->assertJsonPath('data.qc.scanned', 3);

        $this->assertSame(3, $batch->units()->where('status', 'qc_passed')->count());
    }

    public function test_completing_batches_advances_finance_approved_invoice_to_ready_for_delivery(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 1, 'finance_approved');
        $invoice->update(['supply_done' => true]);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();
        $this->postJson("/admin/production-batches/{$batch->id}/start")->assertOk();
        $this->postJson("/admin/production-batches/{$batch->id}/qc-scan-all")->assertOk();
        $this->postJson("/admin/production-batches/{$batch->id}/complete")->assertOk();
        $this->postJson("/admin/production-batches/{$batch->id}/send-to-delivery")->assertOk();

        $this->assertSame('ready_for_delivery', $invoice->fresh()->status->value);

        $this->getJson('/admin/deliveries')
            ->assertOk()
            ->assertJsonPath('data.0.id', $invoice->id);
    }

    public function test_bulk_scrap_creates_warehouse_request_and_marks_units(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 3);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();

        $batchItem = $batch->items()->orderBy('id')->firstOrFail();
        $quantity = min(2, $batchItem->required_quantity);

        $response = $this->postJson("/admin/production-batches/{$batch->id}/scraps", [
            'items' => [[
                'product_id' => $batchItem->product_id,
                'quantity' => $quantity,
                'type' => 'scrap',
                'reason' => 'شکستگی',
            ]],
            'notes' => 'درخواست ضایعات',
        ])->assertOk()
            ->assertJsonPath('data.request.status', 'pending')
            ->assertJsonPath('data.request.items.0.status', 'pending')
            ->assertJsonPath('data.request.items.0.quantity', $quantity)
            ->assertJsonPath('data.request.affected_units', 1)
            ->assertJsonPath('data.batch.items.0.product.unit_of_measure.id', 1);

        $requestId = $response->json('data.request.id');

        $this->assertDatabaseHas('production_scrap_requests', [
            'id' => $requestId,
            'production_batch_id' => $batch->id,
            'status' => 'pending',
            'affected_units' => 1,
        ]);
        $this->assertDatabaseHas('scraps', [
            'production_scrap_request_id' => $requestId,
            'product_id' => $batchItem->product_id,
            'quantity' => $quantity,
            'status' => 'pending',
        ]);
        $delayedBatch = ProductionBatch::whereKeyNot($batch->id)->firstOrFail();
        $this->assertSame(1, (int) $delayedBatch->quantity);
        $this->assertTrue((bool) $delayedBatch->is_delayed);
        $this->assertSame(0, $batch->units()->where('status', 'scrap')->count());
    }

    public function test_scrap_request_resolves_from_warehouse_stock_and_creates_replacement_batch(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $main = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 3);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();

        $batchItem = $batch->items()->orderBy('id')->firstOrFail();
        $quantity = min(2, $batchItem->required_quantity);

        $this->postJson("/admin/production-batches/{$batch->id}/scraps", [
            'items' => [[
                'product_id' => $batchItem->product_id,
                'quantity' => $quantity,
                'type' => 'scrap',
            ]],
        ])->assertOk();

        // Receive the supply order so the product is reserved for this invoice,
        // then top up the on-hand stock the scrap request will issue from.
        $order = SupplyOrder::where('invoice_id', $invoice->id)
            ->whereHas('component', fn ($query) => $query->where('product_id', $batchItem->product_id))
            ->firstOrFail();
        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk();
        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted',
            'delivered_quantity' => $order->component->ordered_quantity,
        ])->assertOk();

        WarehouseStock::query()
            ->where('warehouse_id', $main->id)
            ->where('product_id', $batchItem->product_id)
            ->update(['on_hand' => 10]);

        $scrapRequest = ProductionScrapRequest::firstOrFail();
        $originalQuantity = $batch->quantity;

        $this->postJson("/admin/production-scrap-requests/{$scrapRequest->id}/resolve")
            ->assertOk()
            ->assertJsonPath('data.scrap_request.status', 'completed')
            ->assertJsonPath('data.scrap_request.items.0.status', 'issued')
            ->assertJsonPath('data.scrap_request.items.0.issued_quantity', $quantity)
            ->assertJsonPath('data.scrap_request.items.0.supply_quantity', 0)
            ->assertJsonPath('data.scrap_request.replacement_batch.quantity', 1);

        $this->assertDatabaseHas('warehouse_stock', [
            'warehouse_id' => $main->id,
            'product_id' => $batchItem->product_id,
            'on_hand' => 10 - $quantity,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'warehouse_id' => $main->id,
            'product_id' => $batchItem->product_id,
            'type' => 'issue',
            'quantity' => $quantity,
        ]);
        $this->assertSame($originalQuantity - 1, $batch->fresh()->quantity);
        $this->assertSame(1, ProductionBatch::where('source', 'manual')->count());
        $this->assertSame(4, $batch->items()->where('product_id', $batchItem->product_id)->value('required_quantity'));
    }

    public function test_scrap_request_shortage_creates_supply_order_and_auto_completes_after_approval(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $main = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 3);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();

        $batchItem = $batch->items()->orderBy('id')->firstOrFail();
        $quantity = min(2, $batchItem->required_quantity);

        $this->postJson("/admin/production-batches/{$batch->id}/scraps", [
            'items' => [[
                'product_id' => $batchItem->product_id,
                'quantity' => $quantity,
                'type' => 'scrap',
            ]],
        ])->assertOk();

        $scrapRequest = ProductionScrapRequest::firstOrFail();

        $this->postJson("/admin/production-scrap-requests/{$scrapRequest->id}/resolve")
            ->assertOk()
            ->assertJsonPath('data.scrap_request.status', 'awaiting_supply')
            ->assertJsonPath('data.scrap_request.items.0.status', 'supply_pending')
            ->assertJsonPath('data.scrap_request.items.0.supply_quantity', $quantity);

        $scrapItem = $scrapRequest->scraps()->firstOrFail();
        $order = SupplyOrder::findOrFail($scrapItem->supply_order_id);

        $this->assertSame($scrapItem->supply_quantity, $order->component->ordered_quantity);

        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted',
            'delivered_quantity' => $order->component->ordered_quantity,
        ])->assertOk();

        $scrapRequest->refresh();

        $this->assertSame(ProductionScrapRequestStatus::Completed, $scrapRequest->status);
        $this->assertNotNull($scrapRequest->replacement_batch_id);
        $this->assertDatabaseHas('production_batches', [
            'id' => $scrapRequest->replacement_batch_id,
            'source' => 'manual',
            'quantity' => 1,
        ]);
        $this->assertDatabaseHas('warehouse_stock', [
            'warehouse_id' => $main->id,
            'product_id' => $batchItem->product_id,
            'on_hand' => 0,
        ]);
    }

    public function test_total_production_stop_pauses_and_resumes_batches(): void
    {
        $actor = $this->makeAdmin();
        $manager = $this->makeAdmin();
        $this->actingAs($actor, 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 2);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();
        $this->postJson("/admin/production-batches/{$batch->id}/start")->assertOk();

        $unit = $batch->units()->firstOrFail();
        $this->postJson("/admin/production-units/{$unit->id}/status", ['status' => 'assembled'])->assertOk();

        $reason = RejectionReason::create([
            'context' => 'production_stop',
            'title' => 'خرابی ابزار/تجهیزات',
            'is_active' => true,
        ]);

        $response = $this->postJson('/admin/production/stop', [
            'reason_id' => $reason->id,
            'notes' => 'توقف کامل خط تولید',
            'referred_to' => $manager->id,
        ])->assertOk()
            ->assertJsonPath('data.stop.status', 'active')
            ->assertJsonPath('data.stop.affected_batches_count', 1);

        $stopId = $response->json('data.stop.id');

        $this->assertSame('paused', $batch->fresh()->status->value);
        $this->assertSame('assembled', $unit->fresh()->status->value);
        $this->assertNotNull(ProductionStop::find($stopId));

        $this->getJson('/admin/production/stops/active')
            ->assertOk()
            ->assertJsonPath('data.stop.id', $stopId);

        $this->postJson("/admin/production-stops/{$stopId}/resume")
            ->assertOk()
            ->assertJsonPath('data.stop.status', 'resumed');

        $this->assertSame('started', $batch->fresh()->status->value);
    }

    protected function completeBatch(ProductionBatch $batch): void
    {
        $batch->invoiceItem->invoice->update(['status' => 'production']);

        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();
        $this->postJson("/admin/production-batches/{$batch->id}/start")->assertOk();

        foreach ($batch->units()->get() as $unit) {
            $this->postJson("/admin/production-units/{$unit->id}/status", ['status' => 'assembled'])->assertOk();
            $this->postJson("/admin/production-batches/{$batch->id}/qc-scan", ['barcode' => $unit->assemble_barcode])->assertOk();
        }

        $this->postJson("/admin/production-batches/{$batch->id}/complete")->assertOk();
        $this->postJson("/admin/production-batches/{$batch->id}/send-to-delivery")->assertOk();
    }

    public function test_order_cannot_be_delivered_until_batches_are_completed_and_handed_to_delivery(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 2);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $invoice->update(['status' => 'production']);

        $this->postJson("/admin/deliveries/{$invoice->id}", ['receiver_name' => 'علی'])
            ->assertStatus(422);

        $this->postJson("/admin/production-batches/{$batch->id}/line", ['production_line' => 1])->assertOk();
        $this->postJson("/admin/production-batches/{$batch->id}/start")->assertOk();

        foreach ($batch->units()->get() as $unit) {
            $this->postJson("/admin/production-units/{$unit->id}/status", ['status' => 'assembled'])->assertOk();
            $this->postJson("/admin/production-batches/{$batch->id}/qc-scan", ['barcode' => $unit->assemble_barcode])->assertOk();
        }

        $this->postJson("/admin/production-batches/{$batch->id}/complete")->assertOk();

        $this->postJson("/admin/deliveries/{$invoice->id}", ['receiver_name' => 'علی'])
            ->assertStatus(422);

        $this->postJson("/admin/production-batches/{$batch->id}/send-to-delivery")->assertOk();

        $this->postJson("/admin/deliveries/{$invoice->id}", ['receiver_name' => 'علی'])
            ->assertOk()
            ->assertJsonPath('data.delivery.receiver_name', 'علی')
            ->assertJsonPath('data.delivery_order.status', 'completed');
    }

    public function test_delivery_list_includes_ready_for_delivery_invoice_with_completed_handed_batches(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 1, 'production');
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();

        $this->getJson('/admin/deliveries')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->completeBatch($batch);

        $this->getJson('/admin/deliveries')
            ->assertOk()
            ->assertJsonPath('data.0.id', $invoice->id)
            ->assertJsonPath('data.0.can_deliver', true);
    }

    public function test_order_cannot_be_delivered_when_production_quantity_mismatches(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 2);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->completeBatch($batch);

        $invoice->items()->first()->update(['quantity' => 3]);

        $this->postJson("/admin/deliveries/{$invoice->id}", ['receiver_name' => 'علی'])
            ->assertStatus(422);
    }

    public function test_delivery_listing_shows_partial_batch_progress_and_blocks_until_all_ready(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 3);
        $item = $invoice->items()->firstOrFail();
        $slot = ProductionSlot::firstOrFail();

        $batches = collect();
        for ($i = 0; $i < 3; $i++) {
            $batches->push(ProductionBatch::create([
                'production_slot_id' => $slot->id,
                'invoice_item_id' => $item->id,
                'quantity' => 1,
                'capacity_minutes' => 30,
                'source' => ProductionBatchSource::Manual->value,
                'status' => ProductionBatchStatus::Completed->value,
                'completed_at' => now(),
                'delivered_to_delivery_at' => $i === 0 ? now() : null,
            ]));
        }

        $invoice->update(['status' => 'production']);

        $this->getJson('/admin/deliveries')
            ->assertOk()
            ->assertJsonPath('data.0.id', $invoice->id)
            ->assertJsonPath('data.0.progress', '1/3')
            ->assertJsonPath('data.0.can_deliver', false);

        $this->postJson("/admin/deliveries/{$invoice->id}", ['receiver_name' => 'علی'])
            ->assertStatus(422);

        $batches[1]->update(['delivered_to_delivery_at' => now()]);

        $this->getJson('/admin/deliveries')
            ->assertOk()
            ->assertJsonPath('data.0.progress', '2/3')
            ->assertJsonPath('data.0.can_deliver', false);

        $batches[2]->update(['delivered_to_delivery_at' => now()]);
        $invoice->update(['status' => 'ready_for_delivery']);

        $this->getJson('/admin/deliveries')
            ->assertOk()
            ->assertJsonPath('data.0.progress', '3/3')
            ->assertJsonPath('data.0.can_deliver', true);

        $this->postJson("/admin/deliveries/{$invoice->id}", ['receiver_name' => 'علی'])
            ->assertOk()
            ->assertJsonPath('data.delivery_order.status', 'completed');

        $this->assertSame('completed', $invoice->fresh()->status->value);
    }

    public function test_order_can_be_delivered_to_customer_and_invoice_completes(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 2);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->completeBatch($batch);

        $this->postJson("/admin/deliveries/{$invoice->id}", [
            'receiver_name' => 'علی',
            'notes' => 'تحویل در محل',
        ])->assertOk()
            ->assertJsonPath('data.delivery.receiver_name', 'علی')
            ->assertJsonPath('data.delivery.quantity', 2)
            ->assertJsonPath('data.delivery_order.status', 'completed');

        $this->assertDatabaseHas('customer_deliveries', [
            'invoice_id' => $invoice->id,
            'receiver_name' => 'علی',
            'quantity' => 2,
        ]);
        $this->assertSame('completed', $invoice->fresh()->status->value);

        $this->getJson('/admin/deliveries?status=delivered')
            ->assertOk()
            ->assertJsonPath('data.0.id', $invoice->id)
            ->assertJsonPath('data.0.delivery.receiver_name', 'علی');
    }

    public function test_order_cannot_be_delivered_until_fully_paid(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 1);
        $invoice->update(['total' => 1000]);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $this->completeBatch($batch);

        (new RecordInvoicePaymentAction)->execute(
            $invoice,
            PaymentRole::Settlement,
            PaymentMethod::BankTransfer,
            700,
            [],
            null,
            PaymentStatus::Paid,
            now(),
        );

        $this->postJson("/admin/deliveries/{$invoice->id}", ['receiver_name' => 'علی'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('invoice');

        $this->getJson('/admin/deliveries')
            ->assertOk()
            ->assertJsonPath('data.0.can_deliver', false)
            ->assertJsonPath('data.0.fully_paid', false)
            ->assertJsonPath('data.0.remaining_amount', 300);

        (new RecordInvoicePaymentAction)->execute(
            $invoice,
            PaymentRole::Settlement,
            PaymentMethod::BankTransfer,
            300,
            [],
            null,
            PaymentStatus::Paid,
            now(),
        );

        $this->postJson("/admin/deliveries/{$invoice->id}", ['receiver_name' => 'علی'])
            ->assertOk()
            ->assertJsonPath('data.delivery_order.status', 'completed');
    }

    public function test_deliveries_list_shows_pending_and_delivered_orders(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $pending = $this->makeInvoice($bundle, 1);
        (new ScheduleProductionAction)->execute($pending);
        $this->completeBatch(ProductionBatch::firstOrFail());

        $delivered = $this->makeInvoice($bundle, 1);
        (new ScheduleProductionAction)->execute($delivered);
        $this->completeBatch(ProductionBatch::orderByDesc('id')->firstOrFail());

        $this->postJson("/admin/deliveries/{$delivered->id}", ['receiver_name' => 'رضا'])->assertOk();

        $this->getJson('/admin/deliveries?status=pending')
            ->assertOk()
            ->assertJsonPath('data.0.id', $pending->id)
            ->assertJsonPath('data.0.can_deliver', true);

        $this->getJson('/admin/deliveries?status=delivered')
            ->assertOk()
            ->assertJsonPath('data.0.id', $delivered->id)
            ->assertJsonPath('data.0.delivery.receiver_name', 'رضا');
    }

    public function test_qualification_is_only_available_for_delivered_orders(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $question = CrmQualificationQuestion::create(['question' => 'Q1', 'is_active' => true]);

        $invoice = $this->makeInvoice($bundle, 2);
        (new ScheduleProductionAction)->execute($invoice);
        $this->completeBatch(ProductionBatch::firstOrFail());

        $this->getJson("/admin/deliveries/{$invoice->id}/qualification")->assertStatus(422);
        $this->postJson("/admin/deliveries/{$invoice->id}/qualification", [
            'answers' => [
                ['question_id' => $question->id, 'answer_text' => 'A1', 'score' => 5],
            ],
        ])->assertStatus(422);
    }

    public function test_qualification_answers_are_saved_and_average_is_calculated(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $q1 = CrmQualificationQuestion::create(['question' => 'Q1', 'is_active' => true]);
        $q2 = CrmQualificationQuestion::create(['question' => 'Q2', 'is_active' => true]);
        $q3 = CrmQualificationQuestion::create(['question' => 'Q3', 'is_active' => true]);

        $invoice = $this->makeInvoice($bundle, 2);
        (new ScheduleProductionAction)->execute($invoice);
        $this->completeBatch(ProductionBatch::firstOrFail());
        $this->postJson("/admin/deliveries/{$invoice->id}", ['receiver_name' => 'علی'])->assertOk();
        $this->assignHappyCallSpecialist($invoice);

        $this->postJson("/admin/deliveries/{$invoice->id}/qualification", [
            'answers' => [
                ['question_id' => $q1->id, 'answer_text' => 'A1', 'score' => 8],
                ['question_id' => $q2->id, 'answer_text' => 'A2', 'score' => 9],
                ['question_id' => $q3->id, 'answer_text' => 'A3', 'score' => 7],
            ],
        ])->assertOk()
            ->assertJsonPath('data.qualification.average', 8)
            ->assertJsonPath('data.qualification.completed', true)
            ->assertJsonPath('data.qualification.answered_count', 3)
            ->assertJsonPath('data.qualification.total_count', 3);

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'qualification_average' => 8.0,
        ]);
        $this->assertDatabaseCount('invoice_qualification_answers', 3);
    }

    public function test_qualification_requires_all_active_questions(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $q1 = CrmQualificationQuestion::create(['question' => 'Q1', 'is_active' => true]);
        $q2 = CrmQualificationQuestion::create(['question' => 'Q2', 'is_active' => true]);
        $q3 = CrmQualificationQuestion::create(['question' => 'Q3', 'is_active' => true]);

        $invoice = $this->makeInvoice($bundle, 2);
        (new ScheduleProductionAction)->execute($invoice);
        $this->completeBatch(ProductionBatch::firstOrFail());
        $this->postJson("/admin/deliveries/{$invoice->id}", ['receiver_name' => 'علی'])->assertOk();
        $this->assignHappyCallSpecialist($invoice);

        $this->postJson("/admin/deliveries/{$invoice->id}/qualification", [
            'answers' => [
                ['question_id' => $q1->id, 'answer_text' => 'A1', 'score' => 8],
                ['question_id' => $q2->id, 'answer_text' => 'A2', 'score' => 9],
            ],
        ])->assertOk()
            ->assertJsonPath('data.qualification.average', null)
            ->assertJsonPath('data.qualification.completed', false)
            ->assertJsonPath('data.qualification.answered_count', 2);

        $this->postJson("/admin/deliveries/{$invoice->id}/qualification", [
            'answers' => [
                ['question_id' => $q3->id, 'answer_text' => 'A3', 'score' => 7],
            ],
        ])->assertOk()
            ->assertJsonPath('data.qualification.average', 8)
            ->assertJsonPath('data.qualification.completed', true);
    }

    public function test_completed_qualification_is_frozen_when_questions_change(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $q1 = CrmQualificationQuestion::create(['question' => 'Q1', 'is_active' => true]);
        $q2 = CrmQualificationQuestion::create(['question' => 'Q2', 'is_active' => true]);

        $invoice = $this->makeInvoice($bundle, 2);
        (new ScheduleProductionAction)->execute($invoice);
        $this->completeBatch(ProductionBatch::firstOrFail());
        $this->postJson("/admin/deliveries/{$invoice->id}", ['receiver_name' => 'علی'])->assertOk();
        $this->assignHappyCallSpecialist($invoice);

        $this->postJson("/admin/deliveries/{$invoice->id}/qualification", [
            'answers' => [
                ['question_id' => $q1->id, 'answer_text' => 'A1', 'score' => 8],
                ['question_id' => $q2->id, 'answer_text' => 'A2', 'score' => 9],
            ],
        ])->assertOk()->assertJsonPath('data.qualification.average', 8.5);

        // Edit, add, delete questions.
        $q1->update(['question' => 'Q1 edited']);
        $q3 = CrmQualificationQuestion::create(['question' => 'Q3', 'is_active' => true]);
        $q2->delete();

        // The completed order keeps its snapshot.
        $this->getJson("/admin/deliveries/{$invoice->id}/qualification")
            ->assertOk()
            ->assertJsonPath('data.qualification.average', 8.5)
            ->assertJsonPath('data.qualification.completed', true)
            ->assertJsonPath('data.qualification.total_count', 2)
            ->assertJsonPath('data.qualification.questions.0.question', 'Q1')
            ->assertJsonPath('data.qualification.questions.1.question', 'Q2');

        // A new order uses the current question list.
        $newInvoice = $this->makeInvoice($bundle, 2);
        (new ScheduleProductionAction)->execute($newInvoice);
        $this->completeBatch(ProductionBatch::orderByDesc('id')->firstOrFail());
        $this->postJson("/admin/deliveries/{$newInvoice->id}", ['receiver_name' => 'رضا'])->assertOk();
        $this->assignHappyCallSpecialist($newInvoice);

        $this->getJson("/admin/deliveries/{$newInvoice->id}/qualification")
            ->assertOk()
            ->assertJsonPath('data.qualification.total_count', 2)
            ->assertJsonPath('data.qualification.questions.0.question', 'Q1 edited')
            ->assertJsonPath('data.qualification.questions.1.question', 'Q3');
    }

    public function test_qualification_rejects_score_out_of_range(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $question = CrmQualificationQuestion::create(['question' => 'Q1', 'is_active' => true]);

        $invoice = $this->makeInvoice($bundle, 2);
        (new ScheduleProductionAction)->execute($invoice);
        $this->completeBatch(ProductionBatch::firstOrFail());
        $this->postJson("/admin/deliveries/{$invoice->id}", ['receiver_name' => 'علی'])->assertOk();

        $this->postJson("/admin/deliveries/{$invoice->id}/qualification", [
            'answers' => [
                ['question_id' => $question->id, 'answer_text' => 'A1', 'score' => 11],
            ],
        ])->assertStatus(422);
    }

    public function test_supply_order_listing_exposes_overall_workflow_status(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->postJson("/admin/supply-orders/{$order->id}/accept")->assertOk();

        $this->getJson('/admin/supply-orders')
            ->assertOk()
            ->assertJsonPath('data.0.overall_status', 'awaiting_finance_requirement')
            ->assertJsonPath('data.0.overall_status_label', 'در انتظار تعیین نیاز مالی')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.from', 1)
            ->assertJsonPath('meta.to', 1);

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.overall_status', 'awaiting_finance_requirement')
            ->assertJsonPath('data.supply_order.current_stage', 'buying')
            ->assertJsonPath('data.supply_order.current_stage_state', 'awaiting_finance_requirement')
            ->assertJsonPath('data.supply_order.stages.0.state', 'awaiting_finance_requirement');

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk();

        $this->getJson('/admin/supply-orders')
            ->assertOk()
            ->assertJsonPath('data.0.overall_status', 'awaiting_payment_request')
            ->assertJsonPath('data.0.overall_status_label', 'در انتظار درخواست پرداخت');

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.overall_status', 'awaiting_payment_request')
            ->assertJsonPath('data.supply_order.stages.0.state', 'awaiting_payment_request');

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => false,
        ])->assertOk();

        $this->getJson('/admin/supply-orders')
            ->assertOk()
            ->assertJsonPath('data.0.overall_status', 'awaiting_delivery_date')
            ->assertJsonPath('data.0.overall_status_label', 'در انتظار اعلام تاریخ تحویل');

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.overall_status', 'awaiting_delivery_date')
            ->assertJsonPath('data.supply_order.current_stage', 'warehouse_delivery')
            ->assertJsonPath('data.supply_order.stages.1.state', 'awaiting_delivery_date');
    }

    public function test_supply_order_overall_status_filter_and_metrics_match_derived_status(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $makeOrder = function (array $attributes = [], array $componentAttributes = []): SupplyOrder {
            $warehouse = Warehouse::firstOrCreate(['is_main' => true], ['name' => 'Main']);
            $product = $this->makeVariation('Status '.Str::random(4), 1.0);
            $supplier = $product->primarySupplier()->firstOrFail();

            $order = SupplyOrder::create(array_merge([
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'status' => SupplyOrderStatus::Ordered->value,
                'ordered_at' => now(),
                'net_total' => 1000,
                'tax_amount' => 0,
                'final_amount' => 1000,
                'document_amount' => 1000,
                'requested_amount' => 1000,
            ], $attributes));

            $component = $this->attachComponent($order, $product, 10);

            if ($componentAttributes !== []) {
                $component->update($componentAttributes);
            }

            return $order->fresh(['stages', 'component']);
        };

        $makeRequest = fn (SupplyOrder $order, string $status) => $order->requests()->create([
            'status' => $status,
            'document_amount' => 1000,
            'requested_amount' => 1000,
            'system_amount' => 1000,
        ]);

        $makePaymentOrder = fn (SupplyOrder $order, SupplyOrderRequest $request, array $attributes = []) => $order->paymentOrders()->create(array_merge([
            'supply_order_request_id' => $request->id,
            'amount' => 1000,
            'status' => 'pending',
        ], $attributes));

        $makePostWarehouseOrder = function (array $attributes = []) use ($makeOrder): SupplyOrder {
            $order = $makeOrder($attributes);
            $this->completeBuying($order);
            $order->update([
                'promised_delivery_date' => now(),
                'warehouse_status' => 'accepted',
            ]);
            $order->stages()
                ->whereIn('key', ['warehouse_delivery', 'warehouse_approval'])
                ->update(['status' => 'done']);

            return $order->fresh(['stages', 'component']);
        };

        $orders = [];
        $expected = [];

        $orders['pending'] = $makeOrder();
        $expected['pending'] = 'pending';

        $orders['awaiting_finance_requirement'] = $makeOrder();
        $orders['awaiting_finance_requirement']->stages()->where('key', 'buying')->update(['status' => 'in_progress']);
        $expected['awaiting_finance_requirement'] = 'awaiting_finance_requirement';

        $orders['awaiting_design'] = $makeOrder([], ['is_branding' => true, 'approved_at' => null]);
        $orders['awaiting_design']->stages()->where('key', 'buying')->update(['status' => 'in_progress']);
        $expected['awaiting_design'] = 'awaiting_design';

        $orders['awaiting_supplier_design'] = $makeOrder([], [
            'is_branding' => true,
            'approved_at' => now(),
            'supplier_design_approved' => false,
        ]);
        $orders['awaiting_supplier_design']->stages()->where('key', 'buying')->update(['status' => 'in_progress']);
        $expected['awaiting_supplier_design'] = 'awaiting_supplier_design';

        $orders['awaiting_feasibility'] = $makeOrder([], ['supplier_approved' => false]);
        $orders['awaiting_feasibility']->stages()->where('key', 'buying')->update(['status' => 'in_progress']);
        $expected['awaiting_feasibility'] = 'awaiting_feasibility';

        $orders['awaiting_payment_request'] = $makeOrder(['requires_finance_approval' => true]);
        $orders['awaiting_payment_request']->stages()->where('key', 'buying')->update(['status' => 'in_progress']);
        $expected['awaiting_payment_request'] = 'awaiting_payment_request';

        $orders['payment_request_rejected'] = $makeOrder(['requires_finance_approval' => true]);
        $orders['payment_request_rejected']->stages()->where('key', 'buying')->update(['status' => 'in_progress']);
        $makeRequest($orders['payment_request_rejected'], 'rejected');
        $expected['payment_request_rejected'] = 'payment_request_rejected';

        $orders['awaiting_finance_approval'] = $makeOrder(['requires_finance_approval' => true]);
        $orders['awaiting_finance_approval']->stages()->where('key', 'buying')->update(['status' => 'in_progress']);
        $makeRequest($orders['awaiting_finance_approval'], 'pending');
        $expected['awaiting_finance_approval'] = 'awaiting_finance_approval';

        $orders['awaiting_payment_order'] = $makeOrder(['requires_finance_approval' => true]);
        $orders['awaiting_payment_order']->stages()->where('key', 'buying')->update(['status' => 'in_progress']);
        $makeRequest($orders['awaiting_payment_order'], 'approved');
        $expected['awaiting_payment_order'] = 'awaiting_payment_order';

        $orders['awaiting_payment'] = $makeOrder(['requires_finance_approval' => true]);
        $orders['awaiting_payment']->stages()->where('key', 'buying')->update(['status' => 'in_progress']);
        $request = $makeRequest($orders['awaiting_payment'], 'approved');
        $makePaymentOrder($orders['awaiting_payment'], $request);
        $expected['awaiting_payment'] = 'awaiting_payment';

        $orders['awaiting_supplier_approval'] = $makeOrder(['requires_finance_approval' => true]);
        $orders['awaiting_supplier_approval']->stages()->where('key', 'buying')->update(['status' => 'in_progress']);
        $request = $makeRequest($orders['awaiting_supplier_approval'], 'approved');
        $makePaymentOrder($orders['awaiting_supplier_approval'], $request, ['status' => 'paid']);
        $expected['awaiting_supplier_approval'] = 'awaiting_supplier_approval';

        $orders['ready_to_complete'] = $makeOrder(['requires_finance_approval' => true]);
        $orders['ready_to_complete']->stages()->where('key', 'buying')->update(['status' => 'in_progress']);
        $request = $makeRequest($orders['ready_to_complete'], 'approved');
        $makePaymentOrder($orders['ready_to_complete'], $request, ['status' => 'paid', 'supplier_approved_at' => now()]);
        $expected['ready_to_complete'] = 'ready_to_complete';

        $orders['awaiting_delivery_date'] = $makeOrder();
        $this->completeBuying($orders['awaiting_delivery_date']);
        $expected['awaiting_delivery_date'] = 'awaiting_delivery_date';

        $orders['awaiting_warehouse_receipt'] = $makeOrder();
        $this->completeBuying($orders['awaiting_warehouse_receipt']);
        $orders['awaiting_warehouse_receipt']->update(['promised_delivery_date' => now()]);
        $expected['awaiting_warehouse_receipt'] = 'awaiting_warehouse_receipt';

        $orders['ready_to_complete_warehouse'] = $makeOrder();
        $this->completeBuying($orders['ready_to_complete_warehouse']);
        $orders['ready_to_complete_warehouse']->update([
            'promised_delivery_date' => now(),
            'warehouse_status' => 'accepted',
        ]);
        $orders['ready_to_complete_warehouse']->stages()->where('key', 'warehouse_delivery')->update(['status' => 'done']);
        $expected['ready_to_complete_warehouse'] = 'ready_to_complete';

        $orders['awaiting_warehouse_receipt_wa'] = $makeOrder();
        $this->completeBuying($orders['awaiting_warehouse_receipt_wa']);
        $orders['awaiting_warehouse_receipt_wa']->update(['promised_delivery_date' => now()]);
        $orders['awaiting_warehouse_receipt_wa']->stages()->where('key', 'warehouse_delivery')->update(['status' => 'done']);
        $expected['awaiting_warehouse_receipt_wa'] = 'awaiting_warehouse_receipt';

        $orders['done_warehouse_discrepancy'] = $makeOrder();
        $this->completeBuying($orders['done_warehouse_discrepancy']);
        $orders['done_warehouse_discrepancy']->update([
            'promised_delivery_date' => now(),
            'warehouse_status' => 'accepted_with_issues',
        ]);
        $orders['done_warehouse_discrepancy']->stages()->where('key', 'warehouse_delivery')->update(['status' => 'done']);
        $expected['done_warehouse_discrepancy'] = 'done';

        $orders['awaiting_invoice_upload'] = $makePostWarehouseOrder(['settlement_method' => 'credit']);
        $expected['awaiting_invoice_upload'] = 'awaiting_invoice_upload';

        $orders['awaiting_payment_order_fs'] = $makePostWarehouseOrder(['settlement_method' => 'cash']);
        $makeRequest($orders['awaiting_payment_order_fs'], 'approved');
        $expected['awaiting_payment_order_fs'] = 'awaiting_payment_order';

        $orders['awaiting_payment_fs'] = $makePostWarehouseOrder(['settlement_method' => 'cash']);
        $request = $makeRequest($orders['awaiting_payment_fs'], 'approved');
        $makePaymentOrder($orders['awaiting_payment_fs'], $request);
        $expected['awaiting_payment_fs'] = 'awaiting_payment';

        $orders['awaiting_supplier_approval_fs'] = $makePostWarehouseOrder(['settlement_method' => 'cash']);
        $request = $makeRequest($orders['awaiting_supplier_approval_fs'], 'approved');
        $makePaymentOrder($orders['awaiting_supplier_approval_fs'], $request, ['status' => 'paid']);
        $expected['awaiting_supplier_approval_fs'] = 'awaiting_supplier_approval';

        $orders['done_fs'] = $makePostWarehouseOrder(['settlement_method' => 'cash']);
        $request = $makeRequest($orders['done_fs'], 'approved');
        $makePaymentOrder($orders['done_fs'], $request, ['status' => 'paid', 'supplier_approved_at' => now()]);
        $expected['done_fs'] = 'done';

        $orders['completed'] = $makePostWarehouseOrder(['settlement_method' => 'cash']);
        $orders['completed']->stages()->where('key', 'final_settlement')->update(['status' => 'done']);
        $expected['completed'] = 'completed';

        $orders['cancelled'] = $makeOrder(['status' => SupplyOrderStatus::Cancelled->value]);
        $expected['cancelled'] = 'cancelled';

        $orders['rejected'] = $makeOrder();
        $orders['rejected']->stages()->where('key', 'buying')->update(['status' => 'rejected']);
        $expected['rejected'] = 'rejected';

        $list = $this->getJson('/admin/supply-orders?per_page=100')->assertOk();
        $statusById = collect($list->json('data'))->pluck('overall_status', 'id');

        foreach ($orders as $key => $order) {
            $this->assertSame($expected[$key], $statusById[$order->id], "Unexpected derived overall_status for fixture [{$key}].");
        }

        $expectedIdsByStatus = [];
        foreach ($orders as $key => $order) {
            $expectedIdsByStatus[$expected[$key]][] = $order->id;
        }

        foreach ($expectedIdsByStatus as $status => $ids) {
            $filtered = $this->getJson('/admin/supply-orders?per_page=100&overall_status='.urlencode($status))->assertOk();
            $filteredIds = collect($filtered->json('data'))->pluck('id')->sort()->values()->all();
            sort($ids);

            $this->assertSame($ids, $filteredIds, "SQL overall_status filter drifted from derived status [{$status}].");
        }

        $multi = $this->getJson('/admin/supply-orders?per_page=100&overall_status=pending,cancelled')->assertOk();
        $multiIds = collect($multi->json('data'))->pluck('id')->sort()->values()->all();
        $expectedMultiIds = array_merge($expectedIdsByStatus['pending'], $expectedIdsByStatus['cancelled']);
        sort($expectedMultiIds);
        $this->assertSame($expectedMultiIds, $multiIds);

        $metrics = $list->json('meta.metrics');
        $this->assertSame(count($orders), $metrics['all']);
        $this->assertSame(count($expectedIdsByStatus['pending'] ?? []), $metrics['pending']);
        $this->assertSame(
            count($expectedIdsByStatus['awaiting_design'] ?? []) + count($expectedIdsByStatus['awaiting_supplier_design'] ?? []),
            $metrics['awaiting_design'],
        );
        $this->assertSame(count($expectedIdsByStatus['awaiting_warehouse_receipt'] ?? []), $metrics['awaiting_warehouse_receipt']);
        $this->assertSame(count($expectedIdsByStatus['cancelled'] ?? []), $metrics['cancelled']);
    }

    public function test_warehouse_approval_is_not_actionable_before_delivery_date(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();
        $this->postJson("/admin/supply-orders/{$order->id}/accept")->assertOk();
        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => false,
        ])->assertOk();

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.current_stage', 'warehouse_delivery')
            ->assertJsonPath('data.supply_order.stages.1.state', 'awaiting_delivery_date')
            ->assertJsonPath('data.supply_order.stages.1.can_act', true)
            ->assertJsonPath('data.supply_order.stages.2.state', 'awaiting_delivery_date')
            ->assertJsonPath('data.supply_order.stages.2.can_act', false);
    }

    public function test_supply_order_without_finance_gate_is_auto_approved_with_payment_request(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => false,
        ])->assertOk()
            ->assertJsonPath('data.supply_order.requires_finance_approval', false)
            ->assertJsonPath('data.supply_order.finance_status', 'approved');

        $paymentRequest = SupplyOrderRequest::query()
            ->where('supply_order_id', $order->id)
            ->firstOrFail();

        $this->assertSame('not_required', $paymentRequest->status->value);
        $this->assertSame('automatic', $paymentRequest->approval_mode);
        $this->assertNull($paymentRequest->document_amount);
        $this->assertEquals(1000, (float) $paymentRequest->system_amount);

        $this->assertDatabaseHas('supply_order_stages', [
            'supply_order_id' => $order->id,
            'key' => 'buying',
            'status' => 'done',
        ]);

        $mediaId = $this->uploadReceipt();

        $this->putJson("/admin/supply-orders/{$order->id}/payment-requests/{$paymentRequest->id}/receipt", [
            'receipt_media_id' => $mediaId,
            'document_amount' => 1200,
        ])->assertOk();

        $this->assertEquals(1200, (float) $paymentRequest->fresh()->document_amount);
    }

    public function test_repeated_no_finance_gate_does_not_create_duplicate_payment_requests(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => false,
        ])->assertOk();

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => false,
        ])->assertOk();

        $this->assertSame(1, SupplyOrderRequest::where('supply_order_id', $order->id)->count());
        $this->assertDatabaseHas('supply_order_requests', [
            'supply_order_id' => $order->id,
            'status' => 'not_required',
            'approval_mode' => 'automatic',
        ]);
    }

    public function test_automatic_payment_request_cannot_be_switched_to_finance_gate(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => false,
        ])->assertOk();

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertStatus(422);
    }

    public function test_supply_order_payment_request_finance_approval_and_payment_orders(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->postJson("/admin/supply-orders/{$order->id}/accept")->assertOk();

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk()
            ->assertJsonPath('data.supply_order.finance_status', 'pending_payment_request');

        $mediaId = $this->uploadReceipt();

        $paymentRequest = $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $mediaId,
            'document_amount' => 1200,
            'requested_amount' => 1000,
        ])->assertOk()
            ->assertJsonPath('data.payment_request.status', 'pending')
            ->assertJsonPath('data.payment_request.system_amount', 1000)
            ->json('data.payment_request');

        $this->getJson('/admin/finance/supply-order-payment-requests')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.from', 1)
            ->assertJsonPath('meta.to', 1)
            ->assertJsonPath('meta.metrics.pending', 1)
            ->assertJsonPath('meta.metrics.pending_amount', 1000)
            ->assertJsonPath('meta.metrics.total_system_amount', 1000);

        $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/approve")
            ->assertNotFound();

        $orders = $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/payment-orders", [
            'orders' => [
                ['amount' => 400, 'due_date' => JalaliDate::toJalaliDate(now()), 'method' => 'bank_transfer', 'notes' => 'پرداخت اول', 'mismatch_type' => 'WE'],
                ['amount' => 600, 'due_date' => JalaliDate::toJalaliDate(now()->addDays(10)), 'method' => 'cash', 'mismatch_type' => 'WS'],
            ],
        ])->assertOk()->json('data.payment_orders');

        $this->assertCount(2, $orders);
        $this->assertSame('WE', SupplyOrderRequest::find($paymentRequest['id'])->mismatch_type);
        $this->assertSame('approved', SupplyOrderRequest::find($paymentRequest['id'])->status->value);
        $this->assertSame('approved', $order->fresh()->finance_status->value);
        $this->assertDatabaseHas('supply_order_stages', [
            'supply_order_id' => $order->id,
            'key' => 'buying',
            'status' => 'in_progress',
        ]);

        $this->getJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}")
            ->assertOk()
            ->assertJsonPath('data.payment_request.supply_order.id', $order->id)
            ->assertJsonPath('data.payment_request.supplier.id', $order->supplier_id)
            ->assertJsonPath('data.payment_request.payment_orders_count', 2)
            ->assertJsonPath('data.payment_request.payment_orders_total', 1000)
            ->assertJsonPath('data.payment_request.mismatch_amount', 200)
            ->assertJsonPath('data.payment_request.has_mismatch', true)
            ->assertJsonPath('data.payment_request.mismatch_type', 'WE')
            ->assertJsonPath('data.payment_request.mismatch_type_label', config('supply_order.mismatch_types')['WE'])
            ->assertJsonPath('data.payment_request.remaining_amount', 1200);

        $this->getJson('/admin/finance/supply-order-payment-requests')
            ->assertOk()
            ->assertJsonPath('meta.metrics.payment_orders_count', 2)
            ->assertJsonPath('meta.metrics.payment_orders_amount', 1000)
            ->assertJsonPath('meta.metrics.mismatch', 1)
            ->assertJsonPath('meta.metrics.mismatch_amount', 200);

        $this->getJson('/admin/finance/supply-order-payment-orders')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.from', 1)
            ->assertJsonPath('meta.to', 2)
            ->assertJsonPath('meta.metrics.pending', 2)
            ->assertJsonPath('meta.metrics.pending_amount', 1000)
            ->assertJsonCount(2, 'data');

        $this->getJson("/admin/finance/supply-order-payment-orders/{$orders[0]['id']}")
            ->assertOk()
            ->assertJsonPath('data.payment_order.amount', 400)
            ->assertJsonPath('data.payment_order.method_label', 'انتقال بانکی');

        $receiptId = $this->uploadReceipt('pay-receipt.pdf');
        $chequeId = $this->uploadReceipt('pay-cheque.pdf');

        $this->postJson("/admin/finance/supply-order-payment-orders/{$orders[0]['id']}/pay", [
            'method' => 'bank_transfer',
            'payment_date' => JalaliDate::toJalaliDate(now()),
            'receipt_media_id' => $receiptId,
            'cheque_media_id' => $chequeId,
        ])->assertOk()
            ->assertJsonPath('data.payment_order.status', 'paid')
            ->assertJsonPath('data.payment_order.receipt_media_id', $receiptId)
            ->assertJsonPath('data.payment_order.cheque_media_id', $chequeId)
            ->assertJsonPath('data.payment_order.receipt_url', fn ($url) => is_string($url) && $url !== '')
            ->assertJsonPath('data.payment_order.cheque_url', fn ($url) => is_string($url) && $url !== '');

        $this->assertDatabaseHas('supply_order_stages', [
            'supply_order_id' => $order->id,
            'key' => 'buying',
            'status' => 'in_progress',
        ]);

        $this->postJson("/admin/supply-orders/{$order->id}/payment-orders/{$orders[0]['id']}/approve")
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages.0.state', 'done')
            ->assertJsonPath('data.supply_order.payment_orders.0.receipt_media_id', $receiptId)
            ->assertJsonPath('data.supply_order.payment_orders.0.cheque_media_id', $chequeId)
            ->assertJsonPath('data.supply_order.payment_orders.0.receipt_url', fn ($url) => is_string($url) && $url !== '')
            ->assertJsonPath('data.supply_order.payment_orders.0.cheque_url', fn ($url) => is_string($url) && $url !== '');

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.payment_orders.0.receipt_media_id', $receiptId)
            ->assertJsonPath('data.supply_order.payment_orders.0.cheque_media_id', $chequeId)
            ->assertJsonPath('data.supply_order.payment_orders.0.receipt_url', fn ($url) => is_string($url) && $url !== '')
            ->assertJsonPath('data.supply_order.payment_orders.0.cheque_url', fn ($url) => is_string($url) && $url !== '');

        $this->assertDatabaseHas('supply_order_stages', [
            'supply_order_id' => $order->id,
            'key' => 'buying',
            'status' => 'done',
        ]);
    }

    public function test_payment_orders_require_mismatch_type_when_request_has_mismatch(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk();

        $mediaId = $this->uploadReceipt();

        $paymentRequest = $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $mediaId,
            'document_amount' => 1200,
            'requested_amount' => 1000,
        ])->assertOk()->json('data.payment_request');

        $this->assertTrue($paymentRequest['has_mismatch']);
        $this->assertSame(200, $paymentRequest['mismatch_amount']);
        $this->assertNotEmpty($paymentRequest['mismatch_types']);

        $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/payment-orders", [
            'orders' => [['amount' => 1000, 'due_date' => JalaliDate::toJalaliDate(now())]],
        ])->assertStatus(422)
            ->assertJsonValidationErrors('orders.0.mismatch_type');
    }

    public function test_creating_payment_request_accepts_the_order_and_waits_for_finance(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk();

        $mediaId = $this->uploadReceipt();

        $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $mediaId,
            'document_amount' => 1000,
            'requested_amount' => 1000,
        ])->assertOk();

        $this->assertNotNull($order->fresh()->supplier_accepted_at);
        $this->assertDatabaseHas('supply_order_stages', [
            'supply_order_id' => $order->id,
            'key' => 'buying',
            'status' => 'in_progress',
        ]);

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages.0.key', 'buying')
            ->assertJsonPath('data.supply_order.stages.0.state', 'awaiting_finance_approval')
            ->assertJsonPath('data.supply_order.stages.0.next_action', 'create_payment_order');
    }

    public function test_mismatch_type_is_rejected_when_request_has_no_mismatch(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk();

        $mediaId = $this->uploadReceipt();

        $paymentRequest = $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $mediaId,
            'document_amount' => 1000,
            'requested_amount' => 1000,
        ])->assertOk()->json('data.payment_request');

        $this->assertFalse($paymentRequest['has_mismatch']);

        $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/payment-orders", [
            'orders' => [[
                'amount' => 1000,
                'due_date' => JalaliDate::toJalaliDate(now()),
                'mismatch_type' => 'WE',
            ]],
        ])->assertStatus(422)
            ->assertJsonValidationErrors('orders.0.mismatch_type');
    }

    public function test_buying_awaiting_payment_is_not_actionable(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->postJson("/admin/supply-orders/{$order->id}/accept")->assertOk();

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk();

        $mediaId = $this->uploadReceipt();

        $paymentRequest = $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $mediaId,
            'document_amount' => 1000,
            'requested_amount' => 1000,
        ])->assertOk()->json('data.payment_request');

        $orders = $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/payment-orders", [
            'orders' => [['amount' => 1000, 'due_date' => JalaliDate::toJalaliDate(now())]],
        ])->assertOk()->json('data.payment_orders');

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages.0.state', 'awaiting_payment')
            ->assertJsonPath('data.supply_order.stages.0.can_act', false);

        $receiptId = $this->uploadReceipt('pay-receipt.pdf');

        $this->postJson("/admin/finance/supply-order-payment-orders/{$orders[0]['id']}/pay", [
            'method' => 'bank_transfer',
            'payment_date' => JalaliDate::toJalaliDate(now()),
            'receipt_media_id' => $receiptId,
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/payment-orders/{$orders[0]['id']}/approve")
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages.0.state', 'done');
    }

    public function test_buying_awaiting_supplier_approval_is_not_actionable(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->postJson("/admin/supply-orders/{$order->id}/accept")->assertOk();

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk();

        $mediaId = $this->uploadReceipt();

        $paymentRequest = $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $mediaId,
            'document_amount' => 1000,
            'requested_amount' => 1000,
        ])->assertOk()->json('data.payment_request');

        $orders = $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/payment-orders", [
            'orders' => [['amount' => 1000, 'due_date' => JalaliDate::toJalaliDate(now())]],
        ])->assertOk()->json('data.payment_orders');

        $receiptId = $this->uploadReceipt('pay-receipt.pdf');

        $this->postJson("/admin/finance/supply-order-payment-orders/{$orders[0]['id']}/pay", [
            'method' => 'bank_transfer',
            'payment_date' => JalaliDate::toJalaliDate(now()),
            'receipt_media_id' => $receiptId,
        ])->assertOk();

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages.0.state', 'awaiting_supplier_approval')
            ->assertJsonPath('data.supply_order.stages.0.can_act', false);

        $this->postJson("/admin/supply-orders/{$order->id}/payment-orders/{$orders[0]['id']}/approve")
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages.0.state', 'done');
    }

    public function test_warehouse_delivery_awaiting_receipt_is_not_actionable(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();
        $this->completeBuying($order);

        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk();

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages.1.key', 'warehouse_delivery')
            ->assertJsonPath('data.supply_order.stages.1.state', 'awaiting_warehouse_receipt')
            ->assertJsonPath('data.supply_order.stages.1.can_act', false);

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted',
            'delivered_quantity' => $order->component->ordered_quantity,
        ])->assertOk();
    }

    public function test_cash_invoice_upload_auto_passes(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();
        $this->completeBuying($order);

        $this->putJson("/admin/supply-orders/{$order->id}", ['settlement_method' => 'cash'])
            ->assertOk();

        $this->assertDatabaseHas('supply_order_stages', [
            'supply_order_id' => $order->id,
            'key' => 'invoice_upload',
            'status' => 'done',
        ]);

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages.3.key', 'invoice_upload')
            ->assertJsonPath('data.supply_order.stages.3.status', 'done')
            ->assertJsonPath('data.supply_order.stages.3.state', 'done');
    }

    public function test_supplier_rejection_kills_paid_payment_order_and_requires_new_one(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->postJson("/admin/supply-orders/{$order->id}/accept")->assertOk();

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk();

        $paymentRequest = $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $this->uploadReceipt(),
            'document_amount' => 1200,
            'requested_amount' => 1000,
        ])->assertOk()->json('data.payment_request');

        $firstOrder = $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/payment-orders", [
            'orders' => [
                ['amount' => 1000, 'due_date' => JalaliDate::toJalaliDate(now()), 'method' => 'cash', 'mismatch_type' => 'WE'],
            ],
        ])->assertOk()->json('data.payment_orders.0');

        $this->postJson("/admin/finance/supply-order-payment-orders/{$firstOrder['id']}/pay", [
            'method' => 'bank_transfer',
            'payment_date' => JalaliDate::toJalaliDate(now()),
        ])->assertOk();

        $reason = RejectionReason::create(['context' => 'payment', 'title' => 'Rejected payment', 'is_active' => true]);

        $this->postJson("/admin/supply-orders/{$order->id}/payment-orders/{$firstOrder['id']}/reject", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'Supplier rejected the transfer',
        ])->assertOk()
            ->assertJsonPath('data.supply_order.payment_orders.0.status', 'rejected')
            ->assertJsonPath('data.supply_order.payment_orders.0.status_label', 'رد تامین')
            ->assertJsonPath('data.supply_order.payment_orders.0.rejected_at', 'لحظاتی پیش')
            ->assertJsonPath('data.supply_order.payment_orders.0.rejected_by.id', $admin->id)
            ->assertJsonPath('data.supply_order.payment_orders.0.rejected_by.name', 'Prod Admin')
            ->assertJsonPath('data.supply_order.payment_orders.0.rejection_reason_id', $reason->id)
            ->assertJsonPath('data.supply_order.payment_orders.0.rejection_reason_title', $reason->title)
            ->assertJsonPath('data.supply_order.payment_orders.0.is_rejected', true);

        $this->assertDatabaseHas('supply_order_payment_orders', [
            'id' => $firstOrder['id'],
            'status' => 'rejected',
            'rejection_reason_id' => $reason->id,
        ]);

        // The rejected order is dead: buying asks finance for a new payment
        // order and final settlement no longer counts the rejected row.
        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages.0.state', 'awaiting_payment_order')
            ->assertJsonPath('data.supply_order.stages.0.next_action', 'create_payment_order')
            ->assertJsonPath('data.supply_order.stages.4.state', 'awaiting_payment_order')
            ->assertJsonPath('data.supply_order.stages.4.can_act', false);

        $this->getJson('/admin/finance/supply-order-payment-requests')
            ->assertOk()
            ->assertJsonPath('data.0.latest_payment_order_status', 'rejected')
            ->assertJsonPath('data.0.latest_payment_order_status_label', 'رد تامین');

        // Finance can create a replacement order on the same request; the cap
        // no longer includes the rejected amount.
        $replacement = $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/payment-orders", [
            'orders' => [
                ['amount' => 1000, 'due_date' => JalaliDate::toJalaliDate(now()), 'method' => 'cash', 'mismatch_type' => 'WE'],
            ],
        ])->assertOk()->json('data.payment_orders.0');

        $this->postJson("/admin/finance/supply-order-payment-orders/{$replacement['id']}/pay", [
            'method' => 'bank_transfer',
            'payment_date' => JalaliDate::toJalaliDate(now()),
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/payment-orders/{$replacement['id']}/approve")
            ->assertOk();

        $this->assertDatabaseHas('supply_order_stages', [
            'supply_order_id' => $order->id,
            'key' => 'buying',
            'status' => 'done',
        ]);
        $this->assertDatabaseHas('supply_order_stages', [
            'supply_order_id' => $order->id,
            'key' => 'final_settlement',
            'status' => 'done',
        ]);
        $this->assertDatabaseHas('supply_order_payment_orders', [
            'id' => $firstOrder['id'],
            'status' => 'rejected',
        ]);
    }

    public function test_final_settlement_is_derived_when_all_payment_orders_paid_and_approved(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->postJson("/admin/supply-orders/{$order->id}/accept")->assertOk();

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk();

        $paymentRequest = $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $this->uploadReceipt(),
            'document_amount' => 1200,
            'requested_amount' => 1000,
        ])->assertOk()->json('data.payment_request');

        $orders = $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/payment-orders", [
            'orders' => [
                ['amount' => 400, 'due_date' => JalaliDate::toJalaliDate(now()), 'method' => 'bank_transfer', 'mismatch_type' => 'WE'],
                ['amount' => 600, 'due_date' => JalaliDate::toJalaliDate(now()), 'method' => 'cash', 'mismatch_type' => 'WS'],
            ],
        ])->assertOk()->json('data.payment_orders');

        foreach ($orders as $paymentOrder) {
            $this->postJson("/admin/finance/supply-order-payment-orders/{$paymentOrder['id']}/pay", [
                'method' => 'bank_transfer',
                'payment_date' => JalaliDate::toJalaliDate(now()),
            ])->assertOk();

            $this->postJson("/admin/supply-orders/{$order->id}/payment-orders/{$paymentOrder['id']}/approve")
                ->assertOk();
        }

        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted',
            'delivered_quantity' => $order->component->ordered_quantity,
        ])->assertOk();

        $this->putJson("/admin/supply-orders/{$order->id}", ['settlement_method' => 'cash'])
            ->assertOk();

        $this->assertDatabaseHas('supply_order_stages', [
            'supply_order_id' => $order->id,
            'key' => 'final_settlement',
            'status' => 'done',
        ]);

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.overall_status', 'completed');
    }

    public function test_final_settlement_uses_supplier_approved_total_not_all_active_orders(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->postJson("/admin/supply-orders/{$order->id}/accept")->assertOk();
        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk();

        $paymentRequest = $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $this->uploadReceipt(),
            'document_amount' => 1200,
            'requested_amount' => 1000,
        ])->assertOk()->json('data.payment_request');

        $request = SupplyOrderRequest::findOrFail($paymentRequest['id']);

        // Approved total already reaches the requested amount; an extra pending
        // order must not block final settlement.
        $request->paymentOrders()->create([
            'supply_order_id' => $order->id,
            'amount' => 1000,
            'status' => 'paid',
            'paid_at' => now(),
            'supplier_approved_at' => now(),
            'supplier_approved_by' => $admin->id,
        ]);
        $request->paymentOrders()->create([
            'supply_order_id' => $order->id,
            'amount' => 100,
            'status' => 'pending',
        ]);

        $order->syncFinalSettlementStage();

        $this->assertDatabaseHas('supply_order_stages', [
            'supply_order_id' => $order->id,
            'key' => 'final_settlement',
            'status' => 'done',
        ]);

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages.4.state', 'done');
    }

    public function test_final_settlement_waits_for_more_payment_orders_when_amount_is_short(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->postJson("/admin/supply-orders/{$order->id}/accept")->assertOk();

        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk();

        $paymentRequest = $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $this->uploadReceipt(),
            'document_amount' => 1200,
            'requested_amount' => 1000,
        ])->assertOk()->json('data.payment_request');

        $orders = $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/payment-orders", [
            'orders' => [
                ['amount' => 400, 'due_date' => JalaliDate::toJalaliDate(now()), 'method' => 'bank_transfer', 'mismatch_type' => 'WE'],
            ],
        ])->assertOk()->json('data.payment_orders');

        $this->postJson("/admin/finance/supply-order-payment-orders/{$orders[0]['id']}/pay", [
            'method' => 'bank_transfer',
            'payment_date' => JalaliDate::toJalaliDate(now()),
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/payment-orders/{$orders[0]['id']}/approve")
            ->assertOk();

        $this->assertDatabaseHas('supply_order_stages', [
            'supply_order_id' => $order->id,
            'key' => 'final_settlement',
            'status' => 'pending',
        ]);

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages.4.key', 'final_settlement')
            ->assertJsonPath('data.supply_order.stages.4.state', 'awaiting_payment_order')
            ->assertJsonPath('data.supply_order.stages.4.next_action', null)
            ->assertJsonPath('data.supply_order.stages.4.can_act', false);
    }

    public function test_final_settlement_cannot_be_completed_manually(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();
        $this->completeBuying($order);

        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted',
            'delivered_quantity' => $order->component->ordered_quantity,
        ])->assertOk();

        $this->putJson("/admin/supply-orders/{$order->id}", ['settlement_method' => 'cash'])
            ->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/stages/final_settlement", ['status' => 'done'])
            ->assertStatus(422);
    }

    public function test_operation_shifts_groups_by_date_for_the_modal(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 10);
        $item = $invoice->items()->first();
        $component = $item->components()->first();
        $component->update(['ordered_quantity' => 25]);
        $supplier = $component->product->primarySupplier()->first();

        SupplierQuote::where('product_id', $component->product_id)
            ->where('supplier_id', $supplier->id)
            ->update(['price_ttl' => now()->addDays(30)]);

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => Warehouse::first()->id,
            'invoice_id' => $invoice->id,
            'invoice_item_component_id' => $component->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $component->update(['supply_order_id' => $order->id]);

        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 15,
            'accepted_quantity' => 15,
        ])->assertOk();

        $response = $this->getJson("/admin/supply-orders/{$order->id}/operation-shifts?supply_decision=same")
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'material_ready_date',
                    'earliest_shift_date',
                    'total_minutes',
                    'dates' => [['date', 'shifts']],
                    'shifts',
                ],
            ]);

        $dates = $response->json('data.dates');
        $this->assertNotEmpty($dates);
        $this->assertSame($dates[0]['date'], $dates[0]['shifts'][0]['date']);
        $this->assertSame(
            count($response->json('data.shifts')),
            collect($dates)->sum(fn ($row) => count($row['shifts'])),
        );

        // Dates are Jalali on the wire (Y/m/d), not Gregorian.
        $this->assertMatchesRegularExpression('/^1[34]\d{2}\/\d{2}\/\d{2}$/', $dates[0]['date']);
        $this->assertMatchesRegularExpression('/^1[34]\d{2}\/\d{2}\/\d{2}$/', $response->json('data.material_ready_date'));
        $this->assertMatchesRegularExpression('/^1[34]\d{2}\/\d{2}\/\d{2}$/', $response->json('data.earliest_shift_date'));
    }

    public function test_operation_decision_resplits_order_production_when_second_product_is_delayed(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();

        $invoice = $this->makeInvoice($bundle, 25);

        (new ScheduleProductionAction)->execute($invoice);

        $invoice->load('items.components.supplyOrder', 'productionBatches');

        $item = $invoice->items->first();
        $componentA = $item->components->firstWhere('product_id', $bundle->bomItems->first()->product_id);
        $componentB = $item->components->firstWhere('product_id', $bundle->bomItems->last()->product_id);

        $orderA = $componentA->supplyOrder;
        $orderB = $componentB->supplyOrder;

        // Make both suppliers systematic so the operation decision accepts them.
        SupplierQuote::where('product_id', $componentA->product_id)
            ->where('supplier_id', $orderA->supplier_id)
            ->update(['price_ttl' => now()->addDays(30)]);
        SupplierQuote::where('product_id', $componentB->product_id)
            ->where('supplier_id', $orderB->supplier_id)
            ->update(['price_ttl' => now()->addDays(30)]);

        $originalTotal = (int) $invoice->productionBatches()->where('source', 'auto')->sum('production_batches.quantity');
        $originalMinutes = (int) $invoice->productionBatches()->sum('production_batches.capacity_minutes');

        // A arrives short: 40/50 (missing 10 -> 5 bundle units).
        $this->completeBuying($orderA);
        $this->postJson("/admin/supply-orders/{$orderA->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();
        $this->postJson("/admin/supply-orders/{$orderA->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 40,
            'accepted_quantity' => 40,
        ])->assertOk();

        $slotA = ProductionSlot::where('date', '>=', now()->addDays(6)->toDateString())->firstOrFail();

        $this->postJson("/admin/supply-orders/{$orderA->id}/operation-decision", [
            'supply_decision' => 'same',
            'production_slot_id' => $slotA->id,
        ])->assertOk();

        $delayedAfterA = $invoice->productionBatches()->where('is_delayed', true)->get();
        $this->assertCount(1, $delayedAfterA);
        $this->assertSame(5, (int) $delayedAfterA->first()->quantity);
        $this->assertSame($slotA->id, (int) $delayedAfterA->first()->production_slot_id);

        $reducedTotal = (int) $invoice->productionBatches()->where('source', 'auto')->sum('production_batches.quantity');
        $this->assertSame($originalTotal - 5, $reducedTotal);

        // B arrives short: 20/25 (missing 5 -> 5 bundle units).
        $this->completeBuying($orderB);
        $this->postJson("/admin/supply-orders/{$orderB->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();
        $this->postJson("/admin/supply-orders/{$orderB->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 20,
            'accepted_quantity' => 20,
        ])->assertOk();

        $slotB = ProductionSlot::where('date', '>=', now()->addDays(6)->toDateString())
            ->whereKeyNot($slotA->id)
            ->firstOrFail();

        $this->postJson("/admin/supply-orders/{$orderB->id}/operation-decision", [
            'supply_decision' => 'same',
            'production_slot_id' => $slotB->id,
        ])->assertOk();

        // The previous delayed batch is cancelled and replaced by the new one.
        $delayedAfterB = $invoice->productionBatches()
            ->where('is_delayed', true)
            ->where('status', '!=', ProductionBatchStatus::Cancelled->value)
            ->get();
        $this->assertCount(1, $delayedAfterB);
        $this->assertSame(5, (int) $delayedAfterB->first()->quantity);
        $this->assertSame($slotB->id, (int) $delayedAfterB->first()->production_slot_id);

        // The original batches are not reduced twice.
        $reducedTotalAfterB = (int) $invoice->productionBatches()->where('source', 'auto')->sum('production_batches.quantity');
        $this->assertSame($originalTotal - 5, $reducedTotalAfterB);

        // Total production time is preserved: original + delayed = original total.
        $totalMinutes = (int) $invoice->productionBatches()
            ->where('status', '!=', ProductionBatchStatus::Cancelled->value)
            ->sum('production_batches.capacity_minutes');
        $this->assertSame($originalMinutes, $totalMinutes);
    }

    public function test_same_supplier_complementary_order_auto_approves_buying_stage(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('AutoBuying', 1.0);
        $supplier = $product->primarySupplier()->first();

        SupplierQuote::where('product_id', $product->id)
            ->where('supplier_id', $supplier->id)
            ->update(['price_ttl' => now()->addDays(30)]);

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'settlement_method' => 'credit',
            'document_amount' => 2500000,
            'requested_amount' => 2500000,
        ]);
        $this->attachComponent($order, $product, 25);
        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 15,
            'accepted_quantity' => 15,
        ])->assertOk();

        $this->makeProductionSlots();
        $slot = ProductionSlot::whereDate('date', '>=', now()->addDays(6)->toDateString())->firstOrFail();

        $this->postJson("/admin/supply-orders/{$order->id}/operation-decision", [
            'supply_decision' => 'same',
            'production_slot_id' => $slot->id,
        ])->assertOk();

        $complementary = SupplyOrder::query()
            ->where('parent_supply_order_id', $order->id)
            ->firstOrFail();

        // The buying stage is auto-approved for free complementary orders.
        $this->getJson("/admin/supply-orders/{$complementary->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.stages.0.key', 'buying')
            ->assertJsonPath('data.supply_order.stages.0.status', 'done')
            ->assertJsonPath('data.supply_order.stages.0.state', 'done');
    }

    public function test_warehouse_approval_with_issues_marks_stage_done_with_discrepancy_badge(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('Badge', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 25);
        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted_with_issues',
            'delivered_quantity' => 15,
            'accepted_quantity' => 15,
        ])->assertOk();

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.has_discrepancy', true)
            ->assertJsonPath('data.supply_order.stages.2.key', 'warehouse_approval')
            ->assertJsonPath('data.supply_order.stages.2.status', 'done')
            ->assertJsonPath('data.supply_order.stages.2.state', 'done')
            ->assertJsonPath('data.supply_order.stages.2.badge', 'مغایرت');
    }

    public function test_credit_order_without_uploaded_invoice_shows_awaiting_invoice_upload(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('CreditUpload', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'settlement_method' => 'credit',
            'document_amount' => 1000,
            'requested_amount' => 1000,
        ]);
        $this->attachComponent($order, $product, 25);
        $this->completeBuying($order);
        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => '???',
        ])->assertOk();

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted',
            'delivered_quantity' => 25,
            'accepted_quantity' => 25,
        ])->assertOk();

        // Nothing uploaded yet: the summary must ask for the upload, not for
        // supplier approval. The supplier cannot approve a missing invoice.
        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.overall_status', 'awaiting_invoice_upload')
            ->assertJsonPath('data.supply_order.stages.3.key', 'invoice_upload')
            ->assertJsonPath('data.supply_order.stages.3.state', 'awaiting_invoice_upload')
            ->assertJsonPath('data.supply_order.stages.3.next_action', 'upload_invoice');

        // After the upload the stage completes automatically and final
        // settlement starts. There is no manual "complete invoice upload"
        // action; supplier approval is per payment order in the payment table.
        $mediaId = $this->uploadReceipt('invoice.pdf');
        $this->putJson("/admin/supply-orders/{$order->id}", [
            'invoice_media_id' => $mediaId,
        ])->assertOk();

        $this->assertDatabaseHas('supply_order_stages', [
            'supply_order_id' => $order->id,
            'key' => 'invoice_upload',
            'status' => 'done',
        ]);

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.overall_status', 'awaiting_payment_order')
            ->assertJsonPath('data.supply_order.current_stage', 'final_settlement')
            ->assertJsonPath('data.supply_order.current_stage_state', 'awaiting_payment_order')
            ->assertJsonPath('data.supply_order.stages.3.state', 'done')
            ->assertJsonPath('data.supply_order.stages.3.next_action', null)
            ->assertJsonPath('data.supply_order.stages.3.can_act', false)
            ->assertJsonPath('data.supply_order.stages.4.key', 'final_settlement')
            ->assertJsonPath('data.supply_order.stages.4.state', 'awaiting_payment_order')
            ->assertJsonPath('data.supply_order.stages.4.next_action', null)
            ->assertJsonPath('data.supply_order.stages.4.can_act', false);
    }

    public function test_credit_invoice_upload_updates_the_auto_created_payment_request(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('CreditUploadUpdate', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'settlement_method' => 'credit',
            'final_amount' => 1000,
        ]);
        $this->attachComponent($order, $product, 25);
        $this->completeBuying($order);

        // The auto-created request starts as not_required with the system amount.
        $request = $order->requests()->create([
            'document_amount' => null,
            'requested_amount' => null,
            'system_amount' => 1000,
            'approval_mode' => 'automatic',
            'status' => SupplyOrderRequestStatus::NotRequired->value,
            'approved_at' => now(),
        ]);
        $this->assertSame(SupplyOrderRequestStatus::NotRequired, $request->status);
        $this->assertSame(1000.0, (float) $request->system_amount);

        $mediaId = $this->uploadReceipt('invoice.pdf');
        $this->putJson("/admin/supply-orders/{$order->id}", [
            'invoice_media_id' => $mediaId,
            'document_amount' => 1200,
            'requested_amount' => 1100,
        ])->assertOk();

        $request->refresh();
        $this->assertSame(SupplyOrderRequestStatus::Pending, $request->status);
        $this->assertSame(1200.0, (float) $request->document_amount);
        $this->assertSame(1100.0, (float) $request->requested_amount);
        $this->assertSame($mediaId, $request->invoice_media_id);
    }

    public function test_finance_can_reject_cash_payment_request_and_supplier_uploads_again(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->postJson("/admin/supply-orders/{$order->id}/accept")->assertOk();
        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk();

        $paymentRequest = $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $this->uploadReceipt(),
            'document_amount' => 1200,
            'requested_amount' => 1000,
        ])->assertOk()->json('data.payment_request');

        $reason = RejectionReason::create(['context' => 'supply_order', 'title' => 'Invalid receipt', 'is_active' => true]);

        $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/reject", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'Receipt is not valid',
        ])->assertOk()
            ->assertJsonPath('data.payment_request.status', 'rejected')
            ->assertJsonPath('data.payment_request.can_reject', false)
            ->assertJsonPath('data.supply_order.finance_status', 'pending_payment_request')
            ->assertJsonPath('data.supply_order.document_amount', null)
            ->assertJsonPath('data.supply_order.requested_amount', null)
            ->assertJsonPath('data.supply_order.stages.0.state', 'payment_request_rejected')
            ->assertJsonPath('data.supply_order.stages.0.next_action', 'create_payment_request')
            ->assertJsonPath('data.supply_order.overall_status', 'payment_request_rejected')
            ->assertJsonPath('data.supply_order.overall_status_label', 'درخواست پرداخت رد شده');

        $this->assertDatabaseHas('supply_order_requests', [
            'id' => $paymentRequest['id'],
            'status' => 'rejected',
            'rejection_reason_id' => $reason->id,
        ]);

        // The supplier can upload a new receipt by creating a new request.
        $newRequest = $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $this->uploadReceipt('new-receipt.pdf'),
            'document_amount' => 1200,
            'requested_amount' => 1000,
        ])->assertOk()->json('data.payment_request');

        $this->assertSame('pending', $newRequest['status']);
        $this->assertSame(2, $order->requests()->count());
    }

    public function test_finance_can_reject_credit_invoice_upload_and_supplier_uploads_again(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('CreditRejectUpload', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'settlement_method' => 'credit',
            'final_amount' => 1000,
        ]);
        $this->attachComponent($order, $product, 25);
        $this->completeBuying($order);

        $order->requests()->create([
            'document_amount' => null,
            'requested_amount' => null,
            'system_amount' => 1000,
            'approval_mode' => 'automatic',
            'status' => SupplyOrderRequestStatus::NotRequired->value,
            'approved_at' => now(),
        ]);

        $this->putJson("/admin/supply-orders/{$order->id}", [
            'invoice_media_id' => $this->uploadReceipt('invoice.pdf'),
            'document_amount' => 1200,
            'requested_amount' => 1100,
        ])->assertOk();

        $request = $order->fresh()->latestRequest;
        $this->assertSame(SupplyOrderRequestStatus::Pending, $request->status);

        $reason = RejectionReason::create(['context' => 'supply_order', 'title' => 'Invalid invoice', 'is_active' => true]);

        $this->postJson("/admin/finance/supply-order-payment-requests/{$request->id}/reject", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'Invoice amount is wrong',
        ])->assertOk()
            ->assertJsonPath('data.payment_request.status', 'rejected')
            ->assertJsonPath('data.supply_order.document_amount', null)
            ->assertJsonPath('data.supply_order.requested_amount', null)
            ->assertJsonPath('data.supply_order.stages.3.state', 'awaiting_invoice_upload')
            ->assertJsonPath('data.supply_order.stages.3.next_action', 'upload_invoice');

        $this->assertDatabaseHas('supply_order_stages', [
            'supply_order_id' => $order->id,
            'key' => 'invoice_upload',
            'status' => 'pending',
        ]);

        // A fresh not_required request is prepared for the next upload.
        $this->assertSame(SupplyOrderRequestStatus::NotRequired, $order->fresh()->latestRequest->status);

        $this->putJson("/admin/supply-orders/{$order->id}", [
            'invoice_media_id' => $this->uploadReceipt('new-invoice.pdf'),
            'document_amount' => 1300,
            'requested_amount' => 1200,
        ])->assertOk();

        $this->assertSame(SupplyOrderRequestStatus::Pending, $order->fresh()->latestRequest->status);
        $this->assertDatabaseHas('supply_order_stages', [
            'supply_order_id' => $order->id,
            'key' => 'invoice_upload',
            'status' => 'done',
        ]);
    }

    public function test_requested_amount_cannot_exceed_document_amount_on_supply_order_update(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();

        $this->putJson("/admin/supply-orders/{$order->id}", [
            'document_amount' => 1000,
            'requested_amount' => 1200,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['requested_amount']);
    }

    public function test_requested_amount_cannot_exceed_document_amount_on_payment_request(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();
        $this->postJson("/admin/supply-orders/{$order->id}/accept")->assertOk();
        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk();

        $mediaId = $this->uploadReceipt();

        $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $mediaId,
            'document_amount' => 1000,
            'requested_amount' => 1200,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['requested_amount']);
    }

    public function test_payment_orders_cannot_exceed_document_amount(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();
        $this->postJson("/admin/supply-orders/{$order->id}/accept")->assertOk();
        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk();

        $mediaId = $this->uploadReceipt();
        $paymentRequest = $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $mediaId,
            'document_amount' => 1200,
            'requested_amount' => 1000,
        ])->assertOk()->json('data.payment_request');

        // First batch fills the requested amount but not the document amount.
        $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/payment-orders", [
            'orders' => [
                ['amount' => 600, 'due_date' => JalaliDate::toJalaliDate(now()), 'method' => 'cash', 'mismatch_type' => 'WE'],
                ['amount' => 400, 'due_date' => JalaliDate::toJalaliDate(now()), 'method' => 'cash', 'mismatch_type' => 'WE'],
            ],
        ])->assertOk();

        // The cap is the document amount (1200), so 200 more is still allowed.
        $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/payment-orders", [
            'orders' => [
                ['amount' => 200, 'due_date' => JalaliDate::toJalaliDate(now()), 'method' => 'cash'],
            ],
        ])->assertOk();

        // Exceeding the document amount is rejected.
        $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/payment-orders", [
            'orders' => [
                ['amount' => 1, 'due_date' => JalaliDate::toJalaliDate(now()), 'method' => 'cash'],
            ],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['orders']);
    }

    public function test_supply_order_resource_exposes_total_payable_and_unpaid_amounts(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();
        $this->postJson("/admin/supply-orders/{$order->id}/accept")->assertOk();
        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk();

        $mediaId = $this->uploadReceipt();
        $paymentRequest = $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $mediaId,
            'document_amount' => 1200,
            'requested_amount' => 1000,
        ])->assertOk()->json('data.payment_request');

        $orders = $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/payment-orders", [
            'orders' => [
                ['amount' => 400, 'due_date' => JalaliDate::toJalaliDate(now()), 'method' => 'cash', 'mismatch_type' => 'WE'],
                ['amount' => 600, 'due_date' => JalaliDate::toJalaliDate(now()), 'method' => 'cash', 'mismatch_type' => 'WE'],
            ],
        ])->assertOk()->json('data.payment_orders');

        $this->postJson("/admin/finance/supply-order-payment-orders/{$orders[0]['id']}/pay", [
            'paid_at' => JalaliDate::toJalaliDate(now()),
        ])->assertOk();

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.total_payable_amount', 600)
            ->assertJsonPath('data.supply_order.paid_order_amount', 400)
            ->assertJsonPath('data.supply_order.unpaid_amount', 600);
    }

    public function test_total_payable_is_requested_amount_minus_paid_orders_even_without_pending_orders(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $order = $this->makeFinanceSupplyOrder();
        $this->postJson("/admin/supply-orders/{$order->id}/accept")->assertOk();
        $this->patchJson("/admin/supply-orders/{$order->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertOk();

        $paymentRequest = $this->postJson("/admin/supply-orders/{$order->id}/payment-requests", [
            'receipt_media_id' => $this->uploadReceipt(),
            'document_amount' => 1200,
            'requested_amount' => 1000,
        ])->assertOk()->json('data.payment_request');

        $orders = $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest['id']}/payment-orders", [
            'orders' => [
                ['amount' => 400, 'due_date' => JalaliDate::toJalaliDate(now()), 'method' => 'cash', 'mismatch_type' => 'WE'],
            ],
        ])->assertOk()->json('data.payment_orders');

        $this->postJson("/admin/finance/supply-order-payment-orders/{$orders[0]['id']}/pay", [
            'paid_at' => JalaliDate::toJalaliDate(now()),
        ])->assertOk();

        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.total_payable_amount', 600)
            ->assertJsonPath('data.supply_order.paid_order_amount', 400)
            ->assertJsonPath('data.supply_order.unpaid_amount', 0);
    }

    public function test_stage_rejection_creates_operation_decision(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('RejectStage', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 10);

        $reason = RejectionReason::create([
            'context' => 'supply_order',
            'title' => 'عدم تامین توسط تامین‌کننده',
            'is_active' => true,
        ]);

        $this->postJson("/admin/supply-orders/{$order->id}/stages/buying/reject", [
            'rejection_reason_id' => $reason->id,
            'notes' => 'تماس گرفته شد',
        ])->assertOk();

        $order->refresh();
        $this->assertSame(SupplyOrderStatus::Ordered, $order->status);
        $this->assertTrue($order->is_delayed);
        $this->assertSame('rejected', $order->warehouse_status->value);
        $this->assertSame(10, $order->missing_quantity);
        $this->assertSame(0, $order->accepted_quantity);

        $this->assertDatabaseHas('supply_order_rejections', [
            'supply_order_id' => $order->id,
            'stage_key' => 'buying',
            'rejection_reason_id' => $reason->id,
        ]);

        $this->assertDatabaseHas('operation_decisions', [
            'source_type' => SupplyOrder::class,
            'source_id' => $order->id,
            'delay_cause' => 'supply',
            'delayed_quantity' => 10,
            'decided_at' => null,
        ]);

        $this->assertDatabaseHas('scraps', [
            'source_type' => SupplyOrder::class,
            'source_id' => $order->id,
            'quantity' => 10,
            'type' => 'missing',
            'location' => 'warehouse_delivery',
        ]);
    }

    public function test_stage_rejection_requires_supply_order_reason(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('WrongReason', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 10);

        $reason = RejectionReason::create([
            'context' => 'lead',
            'title' => 'Wrong context',
            'is_active' => true,
        ]);

        $this->postJson("/admin/supply-orders/{$order->id}/stages/buying/reject", [
            'rejection_reason_id' => $reason->id,
        ])->assertStatus(422)->assertJsonValidationErrors('rejection_reason_id');
    }

    public function test_generic_update_stage_cannot_reject(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('GenericReject', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 10);

        $this->postJson("/admin/supply-orders/{$order->id}/stages/buying", [
            'status' => 'rejected',
        ])->assertStatus(422);
    }

    public function test_warehouse_full_rejection_does_not_mark_order_delivered(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('FullReject', 1.0);
        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Full Reject Bundle',
            'bundle_type' => 'odm',
            'minimum_order_quantity' => 1,
            'bom' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);
        $bundle->update(['assemble_time' => 16]);

        $invoice = $this->makeInvoice($bundle, 10);
        $item = $invoice->items()->firstOrFail();
        $component = $item->components()->firstOrFail();
        $supplier = $component->product->primarySupplier()->firstOrFail();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => Warehouse::first()->id,
            'invoice_id' => $invoice->id,
            'invoice_item_component_id' => $component->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $component->update(['supply_order_id' => $order->id]);
        $this->completeBuying($order);

        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk();

        $reason = RejectionReason::create([
            'context' => 'supply_order',
            'title' => 'عدم تحویل کالا',
            'is_active' => true,
        ]);

        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'rejected',
            'rejection_reason_id' => $reason->id,
            'notes' => 'هیچ کالایی تحویل نشد',
        ])->assertOk()
            ->assertJsonPath('data.supply_order.warehouse_status', 'rejected')
            ->assertJsonPath('data.supply_order.accepted_quantity', 0)
            ->assertJsonPath('data.supply_order.missing_quantity', 10);

        $order->refresh();
        $this->assertSame(SupplyOrderStatus::Ordered, $order->status);
        $this->assertTrue($order->is_delayed);
        $this->assertSame(0, $order->component->delivered_quantity);
        $this->assertFalse((bool) $invoice->fresh()->supply_done);

        $this->assertDatabaseHas('supply_order_rejections', [
            'supply_order_id' => $order->id,
            'stage_key' => 'warehouse_approval',
            'rejection_reason_id' => $reason->id,
        ]);

        $this->assertDatabaseHas('operation_decisions', [
            'source_type' => SupplyOrder::class,
            'source_id' => $order->id,
            'delay_cause' => 'supply',
            'delayed_quantity' => 10,
            'decided_at' => null,
        ]);
    }

    public function test_warehouse_incoming_supply_orders_route_metrics_and_filter(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $supplier = Supplier::create(['name' => 'Warehouse Supplier', 'status' => 'approved', 'is_active' => true, 'is_profile_completed' => true]);

        $base = [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'promised_delivery_date' => now()->toDateString(),
        ];

        SupplyOrder::create($base + ['warehouse_status' => null]);
        SupplyOrder::create($base + ['warehouse_status' => 'accepted']);
        SupplyOrder::create($base + ['warehouse_status' => 'accepted_with_issues']);
        SupplyOrder::create($base + ['warehouse_status' => 'rejected']);

        // No promised delivery date -> excluded from the warehouse queue.
        SupplyOrder::create(array_merge($base, [
            'promised_delivery_date' => null,
            'warehouse_status' => 'accepted',
        ]));

        $this->getJson('/admin/warehouse/supply-orders')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.from', 1)
            ->assertJsonPath('meta.to', 4)
            ->assertJsonPath('meta.metrics.all', 4)
            ->assertJsonPath('meta.metrics.incoming', 1)
            ->assertJsonPath('meta.metrics.accepted', 1)
            ->assertJsonPath('meta.metrics.accepted_with_issues', 1)
            ->assertJsonPath('meta.metrics.rejected', 1);

        $this->getJson('/admin/warehouse/supply-orders?warehouse_status=incoming')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.warehouse_status', null);

        $this->getJson('/admin/warehouse/supply-orders?warehouse_status=accepted_with_issues')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.warehouse_status', 'accepted_with_issues');
    }

    public function test_warehouse_specialist_only_handles_assigned_warehouse_incoming(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $own = Warehouse::create(['name' => 'Own', 'is_main' => true]);
        $other = Warehouse::create(['name' => 'Other']);

        $makeOrder = function (Warehouse $warehouse, string $name): SupplyOrder {
            $product = $this->makeVariation($name, 1.0);
            $supplier = $product->primarySupplier()->first();

            $order = SupplyOrder::create([
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'status' => SupplyOrderStatus::Ordered->value,
                'ordered_at' => now(),
            ]);
            $this->attachComponent($order, $product, 10);
            $this->completeBuying($order);

            $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
                'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
                'deliverer_name' => 'علی',
            ])->assertOk();

            return $order->fresh();
        };

        $ownOrder = $makeOrder($own, 'OwnIncoming');
        $otherOrder = $makeOrder($other, 'OtherIncoming');

        $specialist = $this->makeDesignAdmin(['warehouses.view']);
        $own->users()->attach($specialist->id);

        $this->actingAs($specialist, 'admin-api');

        $this->getJson('/admin/warehouse/supply-orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownOrder->id)
            ->assertJsonPath('meta.metrics.all', 1)
            ->assertJsonPath('meta.metrics.incoming', 1);

        $this->getJson("/admin/supply-orders/{$ownOrder->id}")->assertOk();
        $this->getJson("/admin/supply-orders/{$otherOrder->id}")->assertForbidden();

        $this->postJson("/admin/supply-orders/{$otherOrder->id}/warehouse-approve", [
            'status' => 'accepted',
            'delivered_quantity' => 10,
        ])->assertForbidden();

        $this->postJson("/admin/supply-orders/{$ownOrder->id}/warehouse-approve", [
            'status' => 'accepted',
            'delivered_quantity' => 10,
        ])->assertOk()->assertJsonPath('data.supply_order.warehouse_status', 'accepted');

        $this->postJson('/admin/warehouse-stock/adjust', [
            'warehouse_id' => $own->id,
            'product_id' => $ownOrder->component->product_id,
            'quantity' => 5,
        ])->assertForbidden();

        $this->putJson("/admin/warehouses/{$own->id}", ['name' => 'Blocked'])->assertForbidden();
    }

    public function test_warehouse_manage_own_can_accept_assigned_warehouse_incoming(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('OwnAccept', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($order, $product, 10);
        $this->completeBuying($order);

        $this->postJson("/admin/supply-orders/{$order->id}/delivery-date", [
            'promised_delivery_date' => JalaliDate::toJalaliDate(now()),
            'deliverer_name' => 'علی',
        ])->assertOk();

        $ownManager = $this->makeDesignAdmin(['warehouses.manage.own']);
        $warehouse->users()->attach($ownManager->id);

        $this->actingAs($ownManager, 'admin-api');
        $this->getJson("/admin/supply-orders/{$order->id}")->assertOk();
        $this->postJson("/admin/supply-orders/{$order->id}/warehouse-approve", [
            'status' => 'accepted',
            'delivered_quantity' => 10,
        ])->assertOk()->assertJsonPath('data.supply_order.warehouse_status', 'accepted');
    }

    public function test_send_to_delivery_requires_finalized_batches_manage_only(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();
        $invoice = $this->makeInvoice($bundle, 10);
        (new ScheduleProductionAction)->execute($invoice);

        $batch = ProductionBatch::firstOrFail();
        $batch->update(['status' => ProductionBatchStatus::Completed->value]);

        $operationsManager = $this->makeDesignAdmin(['production.operations.manage']);
        $finalizedManager = $this->makeDesignAdmin(['production.finalized-batches.manage']);

        $this->actingAs($operationsManager, 'admin-api');
        $this->postJson("/admin/production-batches/{$batch->id}/send-to-delivery")->assertForbidden();

        $this->actingAs($finalizedManager, 'admin-api');
        $this->postJson("/admin/production-batches/{$batch->id}/send-to-delivery")->assertOk();
    }

    public function test_finance_cannot_create_payment_orders_for_cancelled_supply_order(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('CancelledPay', 1.0);
        $supplier = $product->primarySupplier()->first();

        $order = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Cancelled->value,
            'ordered_at' => now(),
        ]);

        $request = SupplyOrderRequest::create([
            'supply_order_id' => $order->id,
            'document_amount' => 1000,
            'requested_amount' => 1000,
            'system_amount' => 1000,
            'approval_mode' => 'manual',
            'status' => SupplyOrderRequestStatus::Pending->value,
        ]);

        $this->postJson("/admin/finance/supply-order-payment-requests/{$request->id}/payment-orders", [
            'orders' => [['amount' => 500, 'due_date' => JalaliDate::toJalaliDate(now())]],
        ])->assertStatus(422)
            ->assertJsonValidationErrors('payment_request');
    }

    public function test_finance_cannot_create_payment_orders_for_same_supplier_complementary_order(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('FreePay', 1.0);
        $supplier = $product->primarySupplier()->first();

        $parent = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);

        $order = SupplyOrder::create([
            'parent_supply_order_id' => $parent->id,
            'is_delayed' => true,
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'settlement_method' => 'cash',
            'requires_finance_approval' => false,
            'net_total' => 0,
            'tax_amount' => 0,
            'final_amount' => 0,
            'document_amount' => 0,
            'requested_amount' => 0,
        ]);

        $request = SupplyOrderRequest::create([
            'supply_order_id' => $order->id,
            'document_amount' => 0,
            'requested_amount' => 0,
            'system_amount' => 0,
            'approval_mode' => 'manual',
            'status' => SupplyOrderRequestStatus::Pending->value,
        ]);

        $this->postJson("/admin/finance/supply-order-payment-requests/{$request->id}/payment-orders", [
            'orders' => [['amount' => 1, 'due_date' => JalaliDate::toJalaliDate(now())]],
        ])->assertStatus(422)
            ->assertJsonValidationErrors('payment_request');
    }

    public function test_cannot_create_payment_request_for_cancelled_or_free_supply_order(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('CancelledReq', 1.0);
        $supplier = $product->primarySupplier()->first();

        $cancelled = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Cancelled->value,
            'ordered_at' => now(),
            'requires_finance_approval' => true,
            'finance_status' => 'pending_payment_request',
        ]);
        $this->attachComponent($cancelled, $product, 10);

        $this->postJson("/admin/supply-orders/{$cancelled->id}/payment-requests", [
            'document_amount' => 1000,
            'requested_amount' => 1000,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('payment_request');

        $parent = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);

        $free = SupplyOrder::create([
            'parent_supply_order_id' => $parent->id,
            'is_delayed' => true,
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'settlement_method' => 'cash',
            'requires_finance_approval' => false,
            'net_total' => 0,
            'tax_amount' => 0,
            'final_amount' => 0,
            'document_amount' => 0,
            'requested_amount' => 0,
        ]);
        $this->attachComponent($free, $product, 10);

        $this->postJson("/admin/supply-orders/{$free->id}/payment-requests", [
            'document_amount' => 1000,
            'requested_amount' => 1000,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('payment_request');
    }

    public function test_cannot_set_finance_requirement_for_cancelled_or_free_supply_order(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $product = $this->makeVariation('CancelledFinance', 1.0);
        $supplier = $product->primarySupplier()->first();

        $cancelled = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Cancelled->value,
            'ordered_at' => now(),
        ]);
        $this->attachComponent($cancelled, $product, 10);

        $this->patchJson("/admin/supply-orders/{$cancelled->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('requires_finance_approval');

        $parent = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
        ]);

        $free = SupplyOrder::create([
            'parent_supply_order_id' => $parent->id,
            'is_delayed' => true,
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => SupplyOrderStatus::Ordered->value,
            'ordered_at' => now(),
            'settlement_method' => 'cash',
            'requires_finance_approval' => false,
            'net_total' => 0,
            'tax_amount' => 0,
            'final_amount' => 0,
            'document_amount' => 0,
            'requested_amount' => 0,
        ]);
        $this->attachComponent($free, $product, 10);

        $this->patchJson("/admin/supply-orders/{$free->id}/payment-requirement", [
            'requires_finance_approval' => true,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('requires_finance_approval');
    }

    public function test_design_project_assignment_take_and_manager_change_admin(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $bundle = $this->makeBundle();
        $this->makeProductionSlots();
        $invoice = $this->makeInvoice($bundle, 50, 'pre_invoice');

        $this->postJson("/admin/pre-invoices/{$invoice->id}/status", ['status' => 'finance_approved'])->assertOk();

        $project = DesignProject::firstOrFail();
        $item = $project->items()->firstOrFail();
        $brief = $project->finalBrief()->firstOrFail();

        $designManager = $this->makeDesignAdmin(['design-projects.manage']);
        $designOwn = $this->makeDesignAdmin(['design-projects.manage.own']);
        $otherOwn = $this->makeDesignAdmin(['design-projects.manage.own']);
        $designViewer = $this->makeDesignAdmin(['design-projects.view']);
        $noPermission = $this->makeDesignAdmin([]);
        $legacyViewer = $this->makeDesignAdmin(['design.projects.view']);

        $this->actingAs($designOwn, 'admin-api');
        $response = $this->getJson("/admin/design-projects/{$project->id}")->assertOk();
        $row = collect($response->json('data.project.items'))->firstWhere('id', $item->id);
        $this->assertNull($row['assigned_admin_id']);
        $this->assertTrue($row['can_take_task']);
        $this->assertFalse($row['can_edit']);
        $this->assertFalse($row['can_change_admin']);

        $this->putJson("/admin/design-projects/{$project->id}/items/{$item->id}", ['notes' => 'blocked'])
            ->assertForbidden();

        $response = $this->postJson("/admin/design-projects/{$project->id}/items/{$item->id}/take")->assertOk();
        $row = collect($response->json('data.project.items'))->firstWhere('id', $item->id);
        $this->assertSame($designOwn->id, $row['assigned_admin_id']);
        $this->assertTrue($row['is_assigned_to_me']);
        $this->assertTrue($row['can_edit']);
        $this->assertFalse($row['can_take_task']);

        $this->putJson("/admin/design-projects/{$project->id}/items/{$item->id}", ['notes' => 'allowed'])
            ->assertOk();

        $this->postJson("/admin/design-projects/{$project->id}/final-brief/take")->assertOk();
        $this->assertSame($designOwn->id, $brief->fresh()->assigned_admin_id);

        $this->actingAs($otherOwn, 'admin-api');
        $response = $this->getJson("/admin/design-projects/{$project->id}")->assertOk();
        $row = collect($response->json('data.project.items'))->firstWhere('id', $item->id);
        $this->assertSame($designOwn->id, $row['assigned_admin_id']);
        $this->assertSame($designOwn->id, $row['assigned_admin']['id']);
        $this->assertFalse($row['can_take_task']);
        $this->assertFalse($row['can_edit']);

        $this->putJson("/admin/design-projects/{$project->id}/items/{$item->id}", ['notes' => 'blocked'])
            ->assertForbidden();
        $this->postJson("/admin/design-projects/{$project->id}/items/{$item->id}/take")->assertForbidden();
        $this->putJson("/admin/design-projects/{$project->id}/final-brief", ['notes' => 'blocked'])
            ->assertForbidden();

        $this->actingAs($designManager, 'admin-api');
        $response = $this->getJson("/admin/design-projects/{$project->id}")->assertOk();
        $row = collect($response->json('data.project.items'))->firstWhere('id', $item->id);
        $this->assertTrue($row['can_change_admin']);

        $this->putJson("/admin/design-projects/{$project->id}/items/{$item->id}/assignee", [
            'assigned_admin_id' => $otherOwn->id,
        ])->assertOk();
        $this->assertSame($otherOwn->id, $item->fresh()->assigned_admin_id);

        $this->putJson("/admin/design-projects/{$project->id}/items/{$item->id}/assignee", [
            'assigned_admin_id' => null,
        ])->assertOk();
        $this->assertNull($item->fresh()->assigned_admin_id);

        $this->putJson("/admin/design-projects/{$project->id}/final-brief/assignee", [
            'assigned_admin_id' => $otherOwn->id,
        ])->assertOk();
        $this->assertSame($otherOwn->id, $brief->fresh()->assigned_admin_id);

        $this->actingAs($designOwn, 'admin-api');
        $this->getJson('/admin/design-projects')->assertOk();

        $this->actingAs($designViewer, 'admin-api');
        $this->getJson('/admin/design-projects')->assertOk();
        $response = $this->getJson("/admin/design-projects/{$project->id}")->assertOk();
        $row = collect($response->json('data.project.items'))->firstWhere('id', $item->id);
        $this->assertFalse($row['can_take_task']);
        $this->assertFalse($row['can_edit']);
        $this->assertFalse($row['can_change_admin']);
        $this->putJson("/admin/design-projects/{$project->id}/items/{$item->id}", ['notes' => 'blocked'])
            ->assertForbidden();
        $this->postJson("/admin/design-projects/{$project->id}/items/{$item->id}/take")->assertForbidden();
        $this->putJson("/admin/design-projects/{$project->id}/items/{$item->id}/assignee", [
            'assigned_admin_id' => $otherOwn->id,
        ])->assertForbidden();

        $this->actingAs($noPermission, 'admin-api');
        $this->getJson('/admin/design-projects')->assertForbidden();

        $this->actingAs($legacyViewer, 'admin-api');
        $this->getJson('/admin/design-projects')->assertForbidden();

        $this->actingAs($designManager, 'admin-api');
        $ids = collect(
            $this->getJson('/admin/admins?design_permission=manage&per_page=100')
                ->assertOk()
                ->json('data')
        )->pluck('id');

        $this->assertTrue($ids->contains($designManager->id));
        $this->assertTrue($ids->contains($designOwn->id));
        $this->assertTrue($ids->contains($otherOwn->id));
        $this->assertFalse($ids->contains($designViewer->id));
        $this->assertFalse($ids->contains($noPermission->id));
    }
}
