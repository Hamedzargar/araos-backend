<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Coupon;
use App\Models\CouponBudget;
use App\Models\Credit;
use App\Models\Customer;
use App\Models\DataEntryRequest;
use App\Models\DesignProject;
use App\Models\DesignSnapshot;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\ProductionSlot;
use App\Models\SupplyOrder;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Notifications\SupplyOrderDeliveryDateChangedNotification;
use App\Support\NotificationCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Tests\TestCase;

class NotificationCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function makeInvoice(): Invoice
    {
        $customer = Customer::create(['legal_name' => 'Catalog Customer']);
        $lead = Lead::create([
            'customer_id' => $customer->id,
            'stage' => 'funnel_4',
            'lead_code' => (string) random_int(10000, 99999),
        ]);
        $bundle = Bundle::create([
            'name' => 'Catalog Bundle',
            'slug' => 'catalog-bundle-'.random_int(1000, 9999),
            'bundle_type' => 'odm',
            'assemble_time' => 30,
            'minimum_order_quantity' => 1,
        ]);

        $invoice = Invoice::create([
            'lead_id' => $lead->id,
            'pre_invoice_code' => $lead->lead_code,
            'customer_id' => $customer->id,
            'status' => 'pre_invoice',
            'customer_approved' => true,
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'online',
            'payment_mode' => 'advance',
            'items_subtotal' => 1000000,
            'advance_amount' => 400000,
            'remaining_amount' => 600000,
            'total' => 1000000,
        ]);

        $invoice->items()->create([
            'bundle_id' => $bundle->id,
            'quantity' => 1,
            'unit_price' => 1000000,
            'line_total' => 1000000,
            'delivery_timing' => 'normal',
            'delivery_date' => now()->addDays(5)->toDateString(),
        ]);

        return $invoice->fresh(['items']);
    }

    public function test_design_snapshot_created_links_to_design_project_id(): void
    {
        $invoice = $this->makeInvoice();
        $item = $invoice->items()->firstOrFail();
        $project = DesignProject::create(['invoice_item_id' => $item->id]);
        $snapshot = DesignSnapshot::create([
            'invoice_id' => $invoice->id,
            'invoice_item_id' => $item->id,
            'version' => 1,
            'status' => 'draft',
        ]);

        $notification = NotificationCatalog::designSnapshotCreated($snapshot);

        $this->assertSame("/design-projects/{$project->id}", $notification->actionUrl);
        $this->assertSame($project->id, $notification->context['design_project_id']);
        $this->assertSame($invoice->id, $notification->context['invoice_id']);
        $this->assertSame($snapshot->id, $notification->context['design_snapshot_id']);
    }

    public function test_design_snapshot_created_falls_back_to_list_when_no_project(): void
    {
        $invoice = $this->makeInvoice();
        $item = $invoice->items()->firstOrFail();
        $snapshot = DesignSnapshot::create([
            'invoice_id' => $invoice->id,
            'invoice_item_id' => $item->id,
            'version' => 1,
            'status' => 'draft',
        ]);

        $notification = NotificationCatalog::designSnapshotCreated($snapshot);

        $this->assertSame('/design-projects', $notification->actionUrl);
        $this->assertNull($notification->context['design_project_id']);
    }

    public function test_credit_notifications_include_invoice_id_for_role_routing(): void
    {
        $invoice = $this->makeInvoice();
        $credit = Credit::create([
            'invoice_id' => $invoice->id,
            'requested_amount' => 100000,
            'due_date' => '1405/09/01',
            'status' => 'requested',
        ]);

        $notifications = [
            NotificationCatalog::creditRequested($credit),
            NotificationCatalog::creditCustomerConfirmed($credit),
            NotificationCatalog::creditDocumentUploaded($credit),
            NotificationCatalog::creditApproved($credit),
            NotificationCatalog::creditRejected($credit, 'reason'),
            NotificationCatalog::creditConsumed($credit),
            NotificationCatalog::creditCancelled($credit),
        ];

        foreach ($notifications as $notification) {
            $this->assertSame("/credits/{$credit->id}", $notification->actionUrl);
            $this->assertSame($credit->id, $notification->context['credit_id']);
            $this->assertSame($invoice->id, $notification->context['invoice_id']);
        }
    }

    public function test_production_batch_delivery_notifications_include_invoice_id(): void
    {
        $invoice = $this->makeInvoice();
        $item = $invoice->items()->firstOrFail();
        $slot = ProductionSlot::create([
            'date' => now()->toDateString(),
            'shift' => 1,
            'headcount' => 10,
            'status' => 'open',
            'total_capacity' => 4800,
            'critical_capacity' => 1440,
            'consumed_capacity' => 0,
        ]);
        $batch = ProductionBatch::create([
            'production_slot_id' => $slot->id,
            'invoice_item_id' => $item->id,
            'quantity' => 1,
            'capacity_minutes' => 60,
            'source' => 'auto',
        ]);

        foreach ([
            NotificationCatalog::productionBatchCompleted($batch),
            NotificationCatalog::productionBatchSentToDelivery($batch),
        ] as $notification) {
            $this->assertSame('/production-batches', $notification->actionUrl);
            $this->assertSame($invoice->id, $notification->context['invoice_id']);
        }
    }

    public function test_list_and_warehouse_notifications_use_safe_routes(): void
    {
        $budget = CouponBudget::create([
            'year' => 1405,
            'quarter' => 1,
            'amount' => 1000000,
            'status' => 'active',
        ]);
        $coupon = Coupon::create([
            'code' => 'CATALOG-'.random_int(1000, 9999),
            'amount' => 100000,
            'status' => 'unused',
            'coupon_budget_id' => $budget->id,
        ]);
        $warehouse = Warehouse::create(['name' => 'Catalog Warehouse', 'is_main' => true]);
        $product = Product::create([
            'name' => 'Catalog Product',
            'slug' => 'catalog-product-'.random_int(1000, 9999),
            'product_type' => 'general',
        ]);
        $stock = WarehouseStock::create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'on_hand' => 10,
            'reserved' => 0,
        ]);
        $lead = Lead::create([
            'stage' => 'funnel_4',
            'lead_code' => (string) random_int(10000, 99999),
        ]);
        $leadItem = $lead->items()->create([
            'type' => 'custom',
            'custom_name' => 'Catalog item',
        ]);
        $dataEntryRequest = DataEntryRequest::create([
            'lead_id' => $lead->id,
            'lead_item_id' => $leadItem->id,
            'name' => 'Catalog request',
        ]);
        $admin = Admin::create([
            'first_name' => 'Catalog',
            'last_name' => 'Admin',
            'email' => 'catalog'.random_int(1000, 9999).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $this->assertSame('/finance/coupon-budgets', NotificationCatalog::couponBudgetClosed($budget)->actionUrl);
        $this->assertSame('/sales/coupons', NotificationCatalog::couponChanged($coupon, 'created')->actionUrl);
        $this->assertSame('/sales/coupons', NotificationCatalog::couponUsed($coupon)->actionUrl);
        $this->assertSame('/sales/coupons', NotificationCatalog::couponReturned($coupon)->actionUrl);
        $this->assertSame('/warehouses/operations', NotificationCatalog::stockAdjusted($stock, 5)->actionUrl);
        $this->assertSame('/products/data-entry', NotificationCatalog::dataEntryRequestCreated($dataEntryRequest)->actionUrl);
        $this->assertSame('/settings', NotificationCatalog::settingsChanged('general')->actionUrl);
        $this->assertSame('/notifications', NotificationCatalog::passwordChanged($admin)->actionUrl);
    }

    public function test_supply_order_notifications_include_role_routing_context(): void
    {
        $invoice = $this->makeInvoice();
        $item = $invoice->items()->firstOrFail();
        $project = DesignProject::create(['invoice_item_id' => $item->id]);
        $snapshot = DesignSnapshot::create([
            'invoice_id' => $invoice->id,
            'invoice_item_id' => $item->id,
            'version' => 1,
            'status' => 'draft',
        ]);
        $warehouse = Warehouse::create(['name' => 'Supply Warehouse', 'is_main' => true]);
        $order = SupplyOrder::create([
            'warehouse_id' => $warehouse->id,
            'invoice_id' => $invoice->id,
            'design_snapshot_id' => $snapshot->id,
            'status' => 'ordered',
        ]);

        $designReviewed = NotificationCatalog::supplyOrderDesignReviewed($order, true);
        $this->assertSame("/supply-orders/{$order->id}", $designReviewed->actionUrl);
        $this->assertSame($project->id, $designReviewed->context['design_project_id']);
        $this->assertSame($invoice->id, $designReviewed->context['invoice_id']);

        $delayed = NotificationCatalog::supplyOrderDelayed($order, 'reason');
        $this->assertSame($invoice->id, $delayed->context['invoice_id']);

        $warehouseApproved = NotificationCatalog::supplyOrderWarehouseApproved($order, 'accepted');
        $this->assertSame($invoice->id, $warehouseApproved->context['invoice_id']);
    }

    public function test_supply_order_delivery_date_changed_links_to_pre_invoice(): void
    {
        $invoice = $this->makeInvoice();
        $warehouse = Warehouse::create(['name' => 'Delivery Warehouse', 'is_main' => true]);
        $order = SupplyOrder::create([
            'warehouse_id' => $warehouse->id,
            'invoice_id' => $invoice->id,
            'status' => 'ordered',
        ]);

        $payload = (new SupplyOrderDeliveryDateChangedNotification($order, '1405/10/01'))
            ->toDatabase(new AnonymousNotifiable);

        $this->assertSame("/pre-invoices/{$invoice->id}", $payload['action_url']);
    }

    public function test_catalog_csv_documents_action_url_and_route_ids(): void
    {
        $handle = fopen(base_path('docs/notifications-catalog.csv'), 'r');
        $header = fgetcsv($handle, 0, ',', '"', '');
        $this->assertNotFalse($header);

        $columns = array_flip($header);
        foreach (['action_url', 'route_ids', 'role_routes'] as $column) {
            $this->assertArrayHasKey($column, $columns, "CSV is missing the {$column} column");
        }

        $rows = 0;
        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $rows++;
            $status = $row[$columns['Status']] ?? '';
            $actionUrl = $row[$columns['action_url']] ?? '';
            $routeIds = array_filter(explode(',', (string) ($row[$columns['route_ids']] ?? '')));
            $roleRoutes = (string) ($row[$columns['role_routes']] ?? '');

            if ($status === 'Removed') {
                continue;
            }

            $this->assertNotSame('', $actionUrl, "Row {$rows} has no action_url");

            $placeholders = $this->placeholders($actionUrl.' '.$roleRoutes);
            foreach ($placeholders as $placeholder) {
                $this->assertContains(
                    $placeholder,
                    $routeIds,
                    "Row {$rows} uses {{{$placeholder}}} but route_ids does not list it",
                );
            }
        }
        fclose($handle);

        $this->assertSame(146, $rows);
    }

    public function test_catalog_csv_role_routes_cover_feedback_cases(): void
    {
        $handle = fopen(base_path('docs/notifications-catalog.csv'), 'r');
        $header = fgetcsv($handle, 0, ',', '"', '');
        $columns = array_flip($header);
        $rows = [];

        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $rows[$row[$columns['Action / Happening']]] = $row;
        }
        fclose($handle);

        $expectations = [
            'Password changed / reset' => ['/notifications', '', ''],
            'Coupon budget closed' => ['/finance/coupon-budgets', 'coupon_budget_id', 'sales:/sales/coupons'],
            'Coupon created / updated' => ['/sales/coupons', 'coupon_id', ''],
            'Stock adjusted' => ['/warehouses/operations', 'warehouse_id,product_id', ''],
            'Awaiting warehouse approval (incoming)' => ['/supply-orders/{supply_order_id}', 'supply_order_id,warehouse_id', 'warehouse:/supply-orders/{supply_order_id}/warehouse-approval'],
            'Incoming supply order awaiting approval' => ['/supply-orders/{supply_order_id}', 'supply_order_id,warehouse_id', 'warehouse:/warehouses/incoming'],
            'Stock reservation created/released' => ['/pre-invoices/{invoice_id}', 'reservation_id,invoice_id,warehouse_id', 'warehouse:/warehouses/operations'],
            'Design snapshot approved/rejected' => ['/supply-orders/{supply_order_id}', 'supply_order_id,invoice_id,design_project_id', 'design:/design-projects/{design_project_id}'],
            'Payment recorded' => ['/supply-orders/{supply_order_id}', 'supply_order_id,payment_id', 'finance:/finance/supply-order-payment-orders'],
            'Warehouse approval (accepted / accepted_with_issues / rejected)' => ['/supply-orders/{supply_order_id}', 'supply_order_id,invoice_id', 'sales:/pre-invoices/{invoice_id}'],
            'Supply order delayed' => ['/supply-orders/{supply_order_id}', 'supply_order_id,invoice_id', 'sales:/pre-invoices/{invoice_id}; operations:/operation-decisions'],
            'Supply order cancelled' => ['/supply-orders/{supply_order_id}', 'supply_order_id', 'finance:/finance/supply-order-payment-orders'],
            'Final settlement completed' => ['/supply-orders/{supply_order_id}', 'supply_order_id', 'finance:/finance/supply-order-payment-orders'],
            'Overpayment shortfall credit' => ['/supply-orders/{supply_order_id}', 'supplier_credit_id,supply_order_id', 'finance:/finance/supply-order-payment-orders'],
            'Warehouse approval recorded' => ['/supply-orders/{supply_order_id}', 'supply_order_id', 'operations:/operation-decisions'],
            'Batch completed' => ['/production-batches', 'batch_id,invoice_id', 'delivery:/deliveries/{invoice_id}'],
            'Batch sent to delivery' => ['/production-batches', 'batch_id,invoice_id', 'delivery:/deliveries/{invoice_id}'],
            'Batch assigned to line' => ['/production-batches', 'batch_id', ''],
            'Data entry request created' => ['/products/data-entry', 'data_entry_request_id,lead_id', ''],
            'Settings group changed' => ['/settings', 'group', ''],
            'Operation decision changes order delivery date' => ['/pre-invoices/{invoice_id}', 'supply_order_id,invoice_id', ''],
        ];

        foreach ($expectations as $action => [$actionUrl, $routeIds, $roleRoutes]) {
            $this->assertArrayHasKey($action, $rows, "CSV is missing row: {$action}");
            $this->assertSame($actionUrl, $rows[$action][$columns['action_url']], "action_url mismatch for: {$action}");
            $this->assertSame($routeIds, $rows[$action][$columns['route_ids']], "route_ids mismatch for: {$action}");
            $this->assertSame($roleRoutes, $rows[$action][$columns['role_routes']], "role_routes mismatch for: {$action}");
        }
    }

    /**
     * @return array<int, string>
     */
    protected function placeholders(string $value): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $value, $matches);

        return array_values(array_unique($matches[1]));
    }
}
