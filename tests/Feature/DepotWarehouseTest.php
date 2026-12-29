<?php

namespace Tests\Feature;

use App\Actions\Bundle\CreateBundleAction;
use App\Actions\Production\ScheduleProductionAction;
use App\Enums\ProductionBatchStatus;
use App\Enums\StockReservationStatus;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Customer;
use App\Models\CustomerUser;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\ProductionSlot;
use App\Models\StockReservation;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Support\JalaliDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DepotWarehouseTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Depot',
            'last_name' => 'Admin',
            'email' => 'depot'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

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

    /**
     * @return array{bundle: Bundle, a: Product, b: Product}
     */
    protected function makeBundle(): array
    {
        $a = $this->makeVariation('A', 1.0);
        $b = $this->makeVariation('B', 2.0);

        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Depot Bundle',
            'bundle_type' => 'odm',
            'minimum_order_quantity' => 1,
            'bom' => [
                ['product_id' => $a->id, 'quantity' => 2],
                ['product_id' => $b->id, 'quantity' => 1],
            ],
        ]);

        $bundle->update(['assemble_time' => 30]);

        return ['bundle' => $bundle, 'a' => $a, 'b' => $b];
    }

    protected function makeInvoice(Bundle $bundle, int $quantity): Invoice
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
            'status' => 'finance_approved',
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

    protected function receiveOrder(SupplyOrder $order): void
    {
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

    public function test_warehouse_can_be_marked_as_depot_and_filtered(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $depot = $this->postJson('/admin/warehouses', ['name' => 'انبار دپو آراهنر', 'is_depot' => true])
            ->assertOk()
            ->assertJsonPath('data.warehouse.is_depot', true)
            ->json('data.warehouse');

        $main = $this->postJson('/admin/warehouses', ['name' => 'انبار مرکزی', 'is_main' => true])
            ->assertOk()
            ->assertJsonPath('data.warehouse.is_depot', false)
            ->json('data.warehouse');

        // A warehouse cannot be both main and depot.
        $this->postJson('/admin/warehouses', ['name' => 'Both', 'is_main' => true, 'is_depot' => true])
            ->assertStatus(422);

        // The main warehouse cannot be flagged as a depot either.
        $this->putJson("/admin/warehouses/{$main['id']}", ['is_depot' => true])
            ->assertStatus(422);

        // A regular warehouse can be flagged as a depot on update.
        $this->putJson("/admin/warehouses/{$depot['id']}", ['is_depot' => true, 'is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.warehouse.is_depot', true);

        $filtered = $this->getJson('/admin/warehouses?per_page=100&is_depot=1')->assertOk()->json('data');
        $this->assertCount(1, $filtered);
        $this->assertSame($depot['id'], $filtered[0]['id']);
    }

    public function test_product_can_be_assigned_to_depot_warehouse_and_variations_inherit(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $main = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $depot = Warehouse::create(['name' => 'Depot', 'is_depot' => true]);

        $parent = Product::create(['name' => 'Parent', 'slug' => 'parent-'.Str::random(4)]);
        $variation = Product::create(['name' => 'Variation', 'slug' => 'var-'.Str::random(4), 'parent_id' => $parent->id]);

        $this->putJson("/admin/products/{$parent->id}", ['warehouse_id' => $depot->id])
            ->assertOk()
            ->assertJsonPath('data.warehouse_id', $depot->id)
            ->assertJsonPath('data.warehouse.id', $depot->id);

        $this->assertSame($depot->id, $parent->fresh()->warehouse_id);
        $this->assertSame($depot->id, $variation->fresh()->warehouse_id);

        // Only depot warehouses can be assigned.
        $this->putJson("/admin/products/{$parent->id}", ['warehouse_id' => $main->id])
            ->assertStatus(422);

        // Clearing the field falls back to the main warehouse.
        $this->putJson("/admin/products/{$parent->id}", ['warehouse_id' => null])
            ->assertOk()
            ->assertJsonPath('data.warehouse_id', null);

        $this->assertNull($variation->fresh()->warehouse_id);
        $this->assertSame($main->id, $variation->fresh()->destinationWarehouse()?->id);
    }

    public function test_depot_product_scheduling_reserves_depot_stock_and_orders_shortfall_to_depot(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $main = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $depot = Warehouse::create(['name' => 'Depot', 'is_depot' => true]);
        $this->makeProductionSlots();

        $bundle = $this->makeBundle();
        $a = $bundle['a'];
        $b = $bundle['b'];
        $a->update(['warehouse_id' => $depot->id]);

        // Stock in the main warehouse must be ignored for a depot product.
        WarehouseStock::create(['warehouse_id' => $main->id, 'product_id' => $a->id, 'on_hand' => 100, 'reserved' => 0]);
        WarehouseStock::create(['warehouse_id' => $depot->id, 'product_id' => $a->id, 'on_hand' => 30, 'reserved' => 0]);

        $invoice = $this->makeInvoice($bundle['bundle'], 50);

        (new ScheduleProductionAction)->execute($invoice);

        // A needs 100 (2 × 50): 30 reserved from the depot, 70 ordered to the depot.
        $reserved = StockReservation::where('product_id', $a->id)
            ->where('status', StockReservationStatus::Reserved->value)
            ->firstOrFail();
        $this->assertSame($depot->id, $reserved->warehouse_id);
        $this->assertSame(30, $reserved->quantity);

        $pending = StockReservation::where('product_id', $a->id)
            ->where('status', StockReservationStatus::Pending->value)
            ->firstOrFail();
        $this->assertSame($depot->id, $pending->warehouse_id);
        $this->assertSame(70, $pending->quantity);

        $aOrder = SupplyOrder::whereHas('component', fn ($q) => $q->where('product_id', $a->id))->firstOrFail();
        $this->assertSame($depot->id, $aOrder->warehouse_id);

        $bOrder = SupplyOrder::whereHas('component', fn ($q) => $q->where('product_id', $b->id))->firstOrFail();
        $this->assertSame($main->id, $bOrder->warehouse_id);

        $this->assertSame(0, WarehouseStock::where('warehouse_id', $main->id)->where('product_id', $a->id)->value('reserved'));
        $this->assertSame(30, WarehouseStock::where('warehouse_id', $depot->id)->where('product_id', $a->id)->value('reserved'));
    }

    public function test_depot_receipt_and_batch_approval_use_the_depot_warehouse(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $main = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $depot = Warehouse::create(['name' => 'Depot', 'is_depot' => true]);
        $this->makeProductionSlots();

        $bundle = $this->makeBundle();
        $a = $bundle['a'];
        $a->update(['warehouse_id' => $depot->id]);

        WarehouseStock::create(['warehouse_id' => $depot->id, 'product_id' => $a->id, 'on_hand' => 30, 'reserved' => 0]);

        $invoice = $this->makeInvoice($bundle['bundle'], 50);
        (new ScheduleProductionAction)->execute($invoice);

        foreach (SupplyOrder::where('invoice_id', $invoice->id)->get() as $order) {
            $this->receiveOrder($order);
        }

        // Receipt of the depot product lands in the depot (30 + 70), not main.
        $this->assertSame(100, WarehouseStock::where('warehouse_id', $depot->id)->where('product_id', $a->id)->value('on_hand'));
        $this->assertNull(WarehouseStock::where('warehouse_id', $main->id)->where('product_id', $a->id)->first());

        $batch = ProductionBatch::firstOrFail();
        $payload = [
            'items' => $batch->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'accepted_quantity' => $item->required_quantity,
            ])->all(),
        ];

        $this->postJson("/admin/production-batches/{$batch->id}/approve-items", $payload)
            ->assertOk()
            ->assertJsonPath('data.batch.status', ProductionBatchStatus::WaitingForProductionLine->value);

        // The depot stock was issued for the batch.
        $this->assertSame(0, WarehouseStock::where('warehouse_id', $depot->id)->where('product_id', $a->id)->value('on_hand'));
        $this->assertSame(0, WarehouseStock::where('warehouse_id', $main->id)->where('product_id', $bundle['b']->id)->value('on_hand'));
    }

    public function test_manual_supply_order_defaults_to_the_product_depot_warehouse(): void
    {
        $admin = $this->makeAdmin();
        $admin->givePermissionTo(Permission::firstOrCreate([
            'name' => 'supply.officer',
            'guard_name' => 'admin-api',
        ]));
        $this->actingAs($admin, 'admin-api');

        $main = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $depot = Warehouse::create(['name' => 'Depot', 'is_depot' => true]);

        $product = $this->makeVariation('Depot Product', 1.0);
        $product->update(['warehouse_id' => $depot->id]);
        $supplier = $product->primarySupplier()->firstOrFail();
        $supplier->update(['assigned_admin_id' => $admin->id]);

        $response = $this->postJson('/admin/supply-orders', [
            'supplier_id' => $supplier->id,
            'items' => [['product_id' => $product->id, 'quantity' => 10]],
        ])->assertOk()->json('data.supply_orders.0');

        $this->assertSame($depot->id, $response['warehouse_id']);

        // An explicitly chosen warehouse is respected.
        $explicit = $this->postJson('/admin/supply-orders', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $main->id,
            'items' => [['product_id' => $product->id, 'quantity' => 5]],
        ])->assertOk()->json('data.supply_orders.0');

        $this->assertSame($main->id, $explicit['warehouse_id']);
    }

    public function test_product_total_available_stock_sums_all_active_warehouses(): void
    {
        $main = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $depot = Warehouse::create(['name' => 'Depot', 'is_depot' => true]);

        $product = Product::create(['name' => 'Stocked', 'slug' => 'stocked-'.Str::random(4)]);

        WarehouseStock::create(['warehouse_id' => $main->id, 'product_id' => $product->id, 'on_hand' => 10, 'reserved' => 0]);
        WarehouseStock::create(['warehouse_id' => $depot->id, 'product_id' => $product->id, 'on_hand' => 5, 'reserved' => 2]);

        $this->assertSame(13, $product->totalAvailableStock());
    }

    public function test_deleting_a_warehouse_linked_to_products_is_blocked(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $depot = Warehouse::create(['name' => 'Depot', 'is_depot' => true]);
        $product = Product::create(['name' => 'Linked', 'slug' => 'linked-'.Str::random(4), 'warehouse_id' => $depot->id]);

        $this->deleteJson("/admin/warehouses/{$depot->id}")->assertStatus(409);

        $product->update(['warehouse_id' => null]);

        $this->deleteJson("/admin/warehouses/{$depot->id}")->assertOk();
    }

    public function test_product_warehouse_options_lists_only_depot_warehouses_for_product_editors(): void
    {
        $main = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $depot = Warehouse::create(['name' => 'Depot', 'is_depot' => true]);
        $secondDepot = Warehouse::create(['name' => 'Second Depot', 'is_depot' => true]);

        $editor = Admin::create([
            'first_name' => 'Product',
            'last_name' => 'Editor',
            'email' => 'product-editor@example.com',
            'password' => bcrypt('password'),
        ]);
        $editor->givePermissionTo(Permission::firstOrCreate([
            'name' => 'products.manage',
            'guard_name' => 'admin-api',
        ]));

        $this->actingAs($editor, 'admin-api')
            ->getJson('/admin/products/warehouse-options')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $depot->id, 'name' => 'Depot'])
            ->assertJsonFragment(['id' => $secondDepot->id, 'name' => 'Second Depot'])
            ->assertJsonMissing(['id' => $main->id]);

        $other = Admin::create([
            'first_name' => 'No',
            'last_name' => 'Access',
            'email' => 'no-access@example.com',
            'password' => bcrypt('password'),
        ]);

        $this->actingAs($other, 'admin-api')
            ->getJson('/admin/products/warehouse-options')
            ->assertForbidden();
    }
}
