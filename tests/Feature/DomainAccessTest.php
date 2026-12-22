<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Credit;
use App\Models\CrmSlaStage;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceCancellationRequest;
use App\Models\Lead;
use App\Models\Role;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DomainAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(string $email, array $permissions = [], bool $superAdmin = false): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);

        if ($superAdmin) {
            $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);
            $admin->assignRole($role);
        }

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'admin-api',
            ]);
            $admin->givePermissionTo($permission);
        }

        return $admin;
    }

    protected function makeCustomer(string $name = 'Customer'): Customer
    {
        return Customer::create([
            'legal_name' => $name,
            'trade_name' => $name,
        ]);
    }

    protected function makeLead(string $stage = 'funnel_2_1', array $overrides = []): Lead
    {
        $customer = $this->makeCustomer('Lead Customer '.Str::random(6));
        $user = User::create([
            'first_name' => 'Contact',
            'last_name' => 'Person',
            'phone_number' => '09'.random_int(100000000, 999999999),
            'email' => 'contact'.Str::random(6).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $contact = $customer->customerUsers()->create([
            'user_id' => $user->id,
            'organizational_unit' => 'marketing',
            'is_default' => true,
        ]);

        return Lead::create(array_merge([
            'customer_id' => $customer->id,
            'customer_user_id' => $contact->id,
            'stage' => $stage,
        ], $overrides));
    }

    protected function makeInvoice(string $status = 'pre_invoice'): Invoice
    {
        $lead = $this->makeLead('funnel_4');

        return Invoice::create([
            'lead_id' => $lead->id,
            'pre_invoice_code' => (string) random_int(10000, 99999),
            'customer_id' => $lead->customer_id,
            'status' => $status,
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'internal',
            'payment_mode' => 'full',
            'total' => 1000000,
        ]);
    }

    public function test_shared_reference_endpoints_are_open_to_any_admin(): void
    {
        $admin = $this->makeAdmin('reference-admin@example.com');

        $this->actingAs($admin, 'admin-api');
        $this->getJson('/admin/rejection-reasons')->assertOk();
        $this->getJson('/admin/states')->assertOk();
        $this->getJson('/admin/admins/picker')->assertOk();
        $this->getJson('/admin/notifications')->assertOk();
    }

    public function test_input_request_evaluator_can_view_lead_detail_and_notes(): void
    {
        $viewer = $this->makeAdmin('input-evaluator@example.com', ['marketing.input-requests.view']);
        $manager = $this->makeAdmin('input-evaluator-manager@example.com', ['marketing.input-requests.manage']);
        $lead = $this->makeLead('lead', ['is_second_lead' => false]);

        $this->actingAs($viewer, 'admin-api');
        $this->getJson("/admin/leads/{$lead->id}")->assertOk();
        $this->getJson("/admin/leads/{$lead->id}/notes")->assertOk();
        $this->getJson("/admin/input-requests/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.lead_detail.id', $lead->id)
            ->assertJsonStructure(['data' => ['notes']]);
        $this->putJson("/admin/leads/{$lead->id}", ['request_title' => 'Blocked'])->assertForbidden();

        $this->actingAs($manager, 'admin-api');
        $this->putJson("/admin/leads/{$lead->id}", ['request_title' => 'Updated'])->assertOk();
    }

    public function test_crm_second_lead_evaluator_can_view_second_lead_detail(): void
    {
        $viewer = $this->makeAdmin('second-evaluator@example.com', ['crm.leads.view']);
        $manager = $this->makeAdmin('second-evaluator-manager@example.com', ['crm.leads.manage']);
        $lead = $this->makeLead('lead', [
            'is_second_lead' => true,
            'customer_locked' => true,
        ]);

        $this->actingAs($viewer, 'admin-api');
        $this->getJson("/admin/leads/{$lead->id}")->assertOk();
        $this->getJson("/admin/crm/second-leads/{$lead->id}/brief")
            ->assertOk()
            ->assertJsonStructure(['data' => ['lead', 'brief', 'notes']]);
        $this->putJson("/admin/leads/{$lead->id}", ['request_title' => 'Blocked'])->assertForbidden();

        $this->actingAs($manager, 'admin-api');
        $this->putJson("/admin/leads/{$lead->id}", ['request_title' => 'Updated'])->assertOk();
    }

    public function test_sales_negotiator_can_view_and_manage_own_sale_stage_lead(): void
    {
        $negotiator = $this->makeAdmin('negotiator-domain@example.com', ['sales.leads.negotiate']);
        $other = $this->makeAdmin('negotiator-other@example.com', ['sales.leads.negotiate']);
        $superNegotiator = $this->makeAdmin('super-negotiator-domain@example.com', ['sales.leads.super-negotiator']);

        $ownLead = $this->makeLead('funnel_3_1', ['admin_id' => $negotiator->id]);
        $otherLead = $this->makeLead('funnel_3_1', ['admin_id' => $other->id]);

        $this->actingAs($negotiator, 'admin-api');
        $this->getJson("/admin/leads/{$ownLead->id}")->assertOk();
        $this->putJson("/admin/leads/{$ownLead->id}", ['request_title' => 'Own Updated'])->assertOk();
        $this->getJson("/admin/leads/{$otherLead->id}")->assertForbidden();
        $this->putJson("/admin/leads/{$otherLead->id}", ['request_title' => 'Blocked'])->assertForbidden();

        $this->actingAs($superNegotiator, 'admin-api');
        $this->getJson("/admin/leads/{$otherLead->id}")->assertOk();
        $this->putJson("/admin/leads/{$otherLead->id}", ['request_title' => 'Blocked'])->assertForbidden();
    }

    public function test_finance_and_credit_permissions_can_view_related_records(): void
    {
        $invoice = $this->makeInvoice();
        $customer = Customer::findOrFail($invoice->customer_id);
        $credit = Credit::create([
            'invoice_id' => $invoice->id,
            'requested_amount' => 1000,
            'due_date' => now()->addDays(10)->toDateString(),
            'status' => 'requested',
        ]);

        $financeCredits = $this->makeAdmin('finance-credits-domain@example.com', ['finance.credits.view']);
        $this->actingAs($financeCredits, 'admin-api');
        $this->getJson("/admin/customers/{$customer->id}")->assertOk();
        $this->getJson("/admin/pre-invoices/{$invoice->id}")->assertOk();
        $this->getJson("/admin/credits/{$credit->id}")->assertOk();

        $financePayments = $this->makeAdmin('finance-payments-domain@example.com', ['finance.payments.view']);
        $this->actingAs($financePayments, 'admin-api');
        $this->getJson("/admin/finance/pre-invoices/{$invoice->id}")->assertOk();
        $this->getJson("/admin/credits/{$credit->id}")->assertOk();

        $preInvoiceManager = $this->makeAdmin('pre-invoice-credit@example.com', ['sales.pre-invoices.manage']);
        $this->actingAs($preInvoiceManager, 'admin-api');
        $this->postJson("/admin/credits/{$credit->id}/customer", [
            'customer_name' => 'Customer Name',
            'customer_phone' => '09120000000',
        ])->assertOk();

        $creditViewer = $this->makeAdmin('credit-viewer-domain@example.com', ['sales.credits.view']);
        $this->actingAs($creditViewer, 'admin-api');
        $this->getJson("/admin/credits/{$credit->id}")->assertOk();
        $this->postJson("/admin/credits/{$credit->id}/customer", [
            'customer_name' => 'Blocked',
            'customer_phone' => '09120000000',
        ])->assertForbidden();
    }

    public function test_finance_pre_invoice_manage_can_transition_finance_approved_to_supply_only(): void
    {
        $admin = $this->makeAdmin('finance-transition@example.com', ['finance.pre-invoices.manage']);
        $financeApproved = $this->makeInvoice('finance_approved');
        $financeApproved2 = $this->makeInvoice('finance_approved');
        $preInvoice = $this->makeInvoice('pre_invoice');

        $this->actingAs($admin, 'admin-api');
        $this->postJson("/admin/pre-invoices/{$financeApproved->id}/status", ['status' => 'supply'])
            ->assertOk()
            ->assertJsonPath('data.invoice.status', 'supply');
        $this->postJson("/admin/pre-invoices/{$financeApproved2->id}/status", ['status' => 'production'])
            ->assertForbidden();
        $this->postJson("/admin/pre-invoices/{$preInvoice->id}/status", ['status' => 'supply'])
            ->assertForbidden();
    }

    public function test_settings_lookups_allow_manage_permissions(): void
    {
        $productManager = $this->makeAdmin('product-settings-domain@example.com', ['products.manage']);
        $this->actingAs($productManager, 'admin-api');
        $this->getJson('/admin/product-categories')->assertOk();
        $this->getJson('/admin/colors')->assertOk();
        $this->postJson('/admin/product-categories', ['name' => 'Blocked'])->assertForbidden();

        $bundleManager = $this->makeAdmin('bundle-settings-domain@example.com', ['bundles.manage']);
        $this->actingAs($bundleManager, 'admin-api');
        $this->getJson('/admin/bundle-categories')->assertOk();
        $this->getJson('/admin/bundle-tags')->assertOk();
        $this->postJson('/admin/bundle-categories', ['name' => 'Blocked'])->assertForbidden();

        $marketingManager = $this->makeAdmin('marketing-settings-domain@example.com', ['marketing.leads.manage']);
        $this->actingAs($marketingManager, 'admin-api');
        $this->getJson('/admin/input-sources')->assertOk();
        $this->getJson('/admin/lead-categories')->assertOk();
    }

    public function test_supply_order_resource_exposes_invoice_freeze(): void
    {
        $admin = $this->makeAdmin('supply-freeze@example.com', [], true);
        $invoice = $this->makeInvoice('finance_approved');
        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $order = SupplyOrder::create([
            'warehouse_id' => $warehouse->id,
            'invoice_id' => $invoice->id,
            'status' => 'ordered',
            'ordered_at' => now(),
        ]);
        InvoiceCancellationRequest::create([
            'invoice_id' => $invoice->id,
            'status' => 'pending',
            'requested_by' => $admin->id,
        ]);

        $this->actingAs($admin, 'admin-api');
        $this->getJson("/admin/supply-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.supply_order.invoice_frozen', true)
            ->assertJsonPath('data.supply_order.cancellation_pending', true);
    }

    public function test_role_view_permission_allows_read_only_role_access(): void
    {
        $viewer = $this->makeAdmin('role-viewer@example.com', ['admins.roles.view']);
        $role = Role::create([
            'name' => 'test-role',
            'label' => 'Test Role',
            'guard_name' => 'admin-api',
            'team_id' => null,
            'modules' => ['products'],
        ]);

        $this->actingAs($viewer, 'admin-api');
        $this->getJson('/admin/roles')->assertOk();
        $this->getJson("/admin/roles/{$role->id}")->assertOk();
        $this->getJson('/admin/modules')->assertOk();
        $this->getJson('/admin/permissions')->assertOk();
        $this->postJson('/admin/roles', [
            'name' => 'blocked-role',
            'label' => 'Blocked',
            'modules' => ['products'],
            'permissions' => [],
        ])->assertForbidden();
        $this->putJson("/admin/roles/{$role->id}", [
            'label' => 'Blocked',
            'modules' => ['products'],
            'permissions' => [],
        ])->assertForbidden();
        $this->deleteJson("/admin/roles/{$role->id}")->assertForbidden();

        $manager = $this->makeAdmin('role-manager@example.com', ['admins.roles.assign']);
        Permission::firstOrCreate(['name' => 'products.view', 'guard_name' => 'admin-api']);
        $this->actingAs($manager, 'admin-api');
        $this->getJson('/admin/roles')->assertOk();
        $this->postJson('/admin/roles', [
            'name' => 'created-role',
            'label' => 'Created',
            'modules' => ['products'],
            'permissions' => ['products.view'],
        ])->assertCreated();
    }

    public function test_warehouse_manager_can_read_supply_order_for_warehouse_approval(): void
    {
        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $order = SupplyOrder::create([
            'warehouse_id' => $warehouse->id,
            'status' => 'ordered',
            'ordered_at' => now(),
            'promised_delivery_date' => now()->addDay()->toDateString(),
        ]);
        $pendingOrder = SupplyOrder::create([
            'warehouse_id' => $warehouse->id,
            'status' => 'ordered',
            'ordered_at' => now(),
        ]);
        $cancelledOrder = SupplyOrder::create([
            'warehouse_id' => $warehouse->id,
            'status' => 'cancelled',
            'ordered_at' => now(),
            'promised_delivery_date' => now()->addDay()->toDateString(),
        ]);

        $manager = $this->makeAdmin('warehouse-manager-domain@example.com', ['warehouses.manage']);
        $this->actingAs($manager, 'admin-api');
        $this->getJson("/admin/supply-orders/{$order->id}")->assertOk();
        $this->getJson("/admin/supply-orders/{$pendingOrder->id}")->assertForbidden();
        $this->getJson("/admin/supply-orders/{$cancelledOrder->id}")->assertForbidden();

        $ownManager = $this->makeAdmin('warehouse-own-domain@example.com', ['warehouses.manage.own']);
        $warehouse->users()->attach($ownManager->id);
        $this->actingAs($ownManager, 'admin-api');
        $this->getJson("/admin/supply-orders/{$order->id}")->assertOk();

        $unassigned = $this->makeAdmin('warehouse-unassigned-domain@example.com', ['warehouses.manage.own']);
        $this->actingAs($unassigned, 'admin-api');
        $this->getJson("/admin/supply-orders/{$order->id}")->assertForbidden();
    }

    public function test_data_entry_and_product_view_can_read_sales_products(): void
    {
        $dataEntry = $this->makeAdmin('data-entry-sales-products@example.com', ['data-entry-requests.manage']);
        $this->actingAs($dataEntry, 'admin-api');
        $this->getJson('/admin/sales/products')->assertOk();

        $productViewer = $this->makeAdmin('product-viewer-sales-products@example.com', ['products.view']);
        $this->actingAs($productViewer, 'admin-api');
        $this->getJson('/admin/sales/products')->assertOk();

        $none = $this->makeAdmin('none-sales-products@example.com');
        $this->actingAs($none, 'admin-api');
        $this->getJson('/admin/sales/products')->assertForbidden();
    }

    public function test_supply_roles_can_read_supplier_settings(): void
    {
        foreach (['supply.officer', 'supply.printed-officer', 'supply.manager', 'supply.printed-manager'] as $permission) {
            $admin = $this->makeAdmin('supply-settings-'.Str::random(4).'@example.com', [$permission]);
            $this->actingAs($admin, 'admin-api');
            $this->getJson('/admin/suppliers/work-areas')->assertOk();
            $this->getJson('/admin/suppliers/categories')->assertOk();
        }

        $none = $this->makeAdmin('supply-settings-none@example.com');
        $this->actingAs($none, 'admin-api');
        $this->getJson('/admin/suppliers/work-areas')->assertForbidden();
        $this->getJson('/admin/suppliers/categories')->assertForbidden();
    }

    public function test_crm_settings_permissions(): void
    {
        $stage = CrmSlaStage::create([
            'name' => 'Stage 1',
            'key' => 'funnel_1',
            'deadline_hours' => 24,
            'warning_percent' => 75,
        ]);

        $viewer = $this->makeAdmin('crm-settings-viewer@example.com', ['crm.settings.view']);
        $this->actingAs($viewer, 'admin-api');
        $this->getJson('/admin/crm/settings/sla-stages')->assertOk();
        $this->putJson("/admin/crm/settings/sla-stages/{$stage->id}", ['deadline_hours' => 48])->assertForbidden();

        $manager = $this->makeAdmin('crm-settings-manager@example.com', ['crm.settings.manage']);
        $this->actingAs($manager, 'admin-api');
        $this->putJson("/admin/crm/settings/sla-stages/{$stage->id}", ['deadline_hours' => 48])->assertOk();
    }
}
