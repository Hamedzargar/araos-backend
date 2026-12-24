<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Credit;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceCancellationRequest;
use App\Models\InvoicePayment;
use App\Models\Lead;
use App\Models\RejectionReason;
use App\Models\Role;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderPaymentOrder;
use App\Models\SupplyOrderRequest;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PermissionRestructureTest extends TestCase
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

    public function test_crm_customers_view_and_manage_permissions(): void
    {
        $viewer = $this->makeAdmin('customer-viewer@example.com', ['crm.customers.view']);
        $manager = $this->makeAdmin('customer-manager@example.com', ['crm.customers.manage']);
        $customer = $this->makeCustomer('Existing Customer');

        $this->actingAs($viewer, 'admin-api');
        $this->getJson('/admin/customers')->assertOk();
        $this->postJson('/admin/customers', ['legal_name' => 'Blocked'])->assertForbidden();
        $this->putJson("/admin/customers/{$customer->id}", ['legal_name' => 'Blocked'])->assertForbidden();
        $this->deleteJson("/admin/customers/{$customer->id}")->assertForbidden();

        $this->actingAs($manager, 'admin-api');
        $this->getJson('/admin/customers')->assertOk();
        $createdId = $this->postJson('/admin/customers', ['legal_name' => 'Managed Customer'])
            ->assertOk()
            ->json('data.id');
        $this->putJson("/admin/customers/{$createdId}", ['legal_name' => 'Managed Updated'])->assertOk();
        $this->deleteJson("/admin/customers/{$createdId}")->assertNoContent();

        $leadManager = $this->makeAdmin('customer-lead-manager@example.com', ['crm.leads.manage']);
        $this->actingAs($leadManager, 'admin-api');
        $customer = $this->makeCustomer('Lead Manager Customer');
        $this->putJson("/admin/customers/{$customer->id}", ['legal_name' => 'Lead Manager Updated'])->assertOk();
        $this->postJson('/admin/customers', ['legal_name' => 'Blocked'])->assertForbidden();
        $this->deleteJson("/admin/customers/{$customer->id}")->assertForbidden();
    }

    public function test_crm_lead_cartable_permissions_scope_visibility(): void
    {
        $viewer = $this->makeAdmin('cartable-viewer@example.com', ['crm.leads.cartable.view']);
        $manager = $this->makeAdmin('cartable-manager@example.com', ['crm.leads.cartable.manage']);
        $ownManager = $this->makeAdmin('cartable-own@example.com', ['crm.leads.cartable.manage.own']);
        $other = $this->makeAdmin('cartable-other@example.com', ['crm.leads.cartable.view']);

        $ownLead = $this->makeLead('funnel_2_1', [
            'is_second_lead' => true,
            'admin_id' => $ownManager->id,
        ]);
        $otherLead = $this->makeLead('funnel_2_1', [
            'is_second_lead' => true,
            'admin_id' => $other->id,
        ]);
        $regularLead = $this->makeLead('funnel_2_1', [
            'is_second_lead' => false,
            'admin_id' => $ownManager->id,
        ]);

        $this->actingAs($viewer, 'admin-api');
        $ids = collect($this->getJson('/admin/crm/leads/my?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($ownLead->id));
        $this->assertTrue($ids->contains($otherLead->id));
        $this->getJson("/admin/leads/{$ownLead->id}")->assertOk();
        $this->getJson("/admin/leads/{$regularLead->id}")->assertForbidden();
        $this->putJson("/admin/leads/{$ownLead->id}", ['request_title' => 'Blocked'])->assertForbidden();

        $this->actingAs($manager, 'admin-api');
        $ids = collect($this->getJson('/admin/crm/leads/my?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($ownLead->id));
        $this->assertTrue($ids->contains($otherLead->id));
        $this->putJson("/admin/leads/{$otherLead->id}", ['request_title' => 'Managed'])->assertOk();

        $this->actingAs($ownManager, 'admin-api');
        $ids = collect($this->getJson('/admin/crm/leads/my?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($ownLead->id));
        $this->assertFalse($ids->contains($otherLead->id));
        $this->putJson("/admin/leads/{$ownLead->id}", ['request_title' => 'Own Updated'])->assertOk();
        $this->putJson("/admin/leads/{$otherLead->id}", ['request_title' => 'Blocked'])->assertForbidden();

        $noAccess = $this->makeAdmin('cartable-none@example.com');
        $this->actingAs($noAccess, 'admin-api');
        $this->getJson('/admin/crm/leads/my')->assertForbidden();
    }

    public function test_marketing_input_requests_view_and_manage_permissions(): void
    {
        $viewer = $this->makeAdmin('input-viewer@example.com', ['marketing.input-requests.view']);
        $manager = $this->makeAdmin('input-manager@example.com', ['marketing.input-requests.manage']);
        $lead = $this->makeLead('lead', ['is_second_lead' => false]);
        $approveLead = $this->makeLead('lead', ['is_second_lead' => false]);

        $this->actingAs($viewer, 'admin-api');
        $this->getJson('/admin/input-requests')->assertOk();
        $this->getJson("/admin/input-requests/{$lead->id}")->assertOk();
        $this->getJson('/admin/lead-rejection-reasons')->assertOk();
        $this->postJson("/admin/input-requests/{$approveLead->id}/approve", ['pool' => 'first_pool'])->assertForbidden();

        $this->actingAs($manager, 'admin-api');
        $this->getJson('/admin/input-requests')->assertOk();
        $this->postJson("/admin/input-requests/{$approveLead->id}/approve", ['pool' => 'first_pool'])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_1_1');
    }

    public function test_crm_second_lead_evaluation_view_and_manage_permissions(): void
    {
        $viewer = $this->makeAdmin('second-viewer@example.com', ['crm.leads.view']);
        $manager = $this->makeAdmin('second-manager@example.com', ['crm.leads.manage']);
        $prospector = $this->makeAdmin('second-prospector@example.com', ['marketing.leads.prospector']);
        $negotiator = $this->makeAdmin('second-negotiator@example.com', ['sales.leads.negotiate']);
        $lead = $this->makeLead('lead', [
            'is_second_lead' => true,
            'customer_locked' => true,
        ]);

        $this->actingAs($viewer, 'admin-api');
        $this->getJson('/admin/crm/second-leads')->assertOk();
        $this->getJson("/admin/crm/second-leads/{$lead->id}/brief")->assertOk();
        $this->postJson("/admin/crm/second-leads/{$lead->id}/evaluate", [
            'prospector_id' => $prospector->id,
            'negotiator_id' => $negotiator->id,
        ])->assertForbidden();

        $this->actingAs($manager, 'admin-api');
        $this->getJson('/admin/crm/second-leads')->assertOk();
        $this->postJson("/admin/crm/second-leads/{$lead->id}/evaluate", [
            'prospector_id' => $prospector->id,
            'negotiator_id' => $negotiator->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_2_1');
    }

    public function test_production_monitoring_finalized_batches_and_deliveries_permissions(): void
    {
        $monitoringViewer = $this->makeAdmin('monitoring-viewer@example.com', ['production.monitoring.view']);
        $batchesViewer = $this->makeAdmin('batches-viewer@example.com', ['production.batches.view']);
        $batchesManager = $this->makeAdmin('batches-manager@example.com', ['production.batches.manage']);
        $operationsViewer = $this->makeAdmin('operations-viewer@example.com', ['production.operations.view']);
        $operationsManager = $this->makeAdmin('operations-manager@example.com', ['production.operations.manage']);
        $finalizedViewer = $this->makeAdmin('finalized-viewer@example.com', ['production.finalized-batches.view']);
        $finalizedManager = $this->makeAdmin('finalized-manager@example.com', ['production.finalized-batches.manage']);
        $deliveryViewer = $this->makeAdmin('delivery-viewer@example.com', ['production.deliveries.view']);
        $deliveryManager = $this->makeAdmin('delivery-manager@example.com', ['production.deliveries.manage']);

        $this->actingAs($monitoringViewer, 'admin-api');
        $this->getJson('/admin/production/monitoring')->assertOk();
        $this->getJson('/admin/production/finalized-batches')->assertForbidden();
        $this->getJson('/admin/deliveries')->assertForbidden();

        $this->actingAs($batchesViewer, 'admin-api');
        $this->getJson('/admin/production-batches')->assertOk();
        $this->postJson('/admin/production/stop', [])->assertForbidden();
        $this->getJson('/admin/production/monitoring')->assertForbidden();

        $this->actingAs($batchesManager, 'admin-api');
        $this->getJson('/admin/production-batches')->assertOk();
        $this->postJson('/admin/production/stop', [])->assertForbidden();

        $this->actingAs($operationsViewer, 'admin-api');
        $this->getJson('/admin/production/monitoring')->assertOk();
        $this->getJson('/admin/production/stop-reasons')->assertOk();
        $this->getJson('/admin/production/stops/active')->assertOk();
        $this->getJson('/admin/production/config')->assertOk();
        $this->getJson('/admin/production-batches')->assertForbidden();
        $this->postJson('/admin/production/stop', [])->assertForbidden();

        $this->actingAs($operationsManager, 'admin-api');
        $this->postJson('/admin/production/stop', [])->assertStatus(422);
        $this->getJson('/admin/production-batches')->assertForbidden();

        $this->actingAs($finalizedViewer, 'admin-api');
        $this->getJson('/admin/production/finalized-batches')->assertOk();

        $this->actingAs($finalizedManager, 'admin-api');
        $this->getJson('/admin/production/finalized-batches')->assertOk();

        $this->actingAs($deliveryViewer, 'admin-api');
        $this->getJson('/admin/deliveries')->assertOk();
        $invoice = $this->makeInvoice('ready_for_delivery');
        $this->postJson("/admin/deliveries/{$invoice->id}", ['receiver_name' => 'Receiver'])->assertForbidden();

        $this->actingAs($deliveryManager, 'admin-api');
        $this->getJson('/admin/deliveries')->assertOk();
        $this->postJson("/admin/deliveries/{$invoice->id}", ['receiver_name' => 'Receiver'])->assertStatus(422);
    }

    public function test_finance_permissions_use_view_and_manage(): void
    {
        $preViewer = $this->makeAdmin('finance-pre-viewer@example.com', ['finance.pre-invoices.view']);
        $preManager = $this->makeAdmin('finance-pre-manager@example.com', ['finance.pre-invoices.manage']);
        $cancelViewer = $this->makeAdmin('finance-cancel-viewer@example.com', ['finance.cancellation-requests.view']);
        $cancelManager = $this->makeAdmin('finance-cancel-manager@example.com', ['finance.cancellation-requests.manage']);
        $debtViewer = $this->makeAdmin('finance-debt-viewer@example.com', ['finance.customer-debts.view']);
        $budgetViewer = $this->makeAdmin('finance-budget-viewer@example.com', ['finance.coupon-budgets.view']);
        $budgetManager = $this->makeAdmin('finance-budget-manager@example.com', ['finance.coupon-budgets.manage']);
        $creditViewer = $this->makeAdmin('finance-credit-viewer@example.com', ['finance.credits.view']);
        $creditManager = $this->makeAdmin('finance-credit-manager@example.com', ['finance.credits.manage']);
        $paymentViewer = $this->makeAdmin('finance-payment-viewer@example.com', ['finance.payments.view']);
        $paymentManager = $this->makeAdmin('finance-payment-manager@example.com', ['finance.payments.manage']);
        $requestViewer = $this->makeAdmin('finance-request-viewer@example.com', ['finance.supply-order-payment-requests.view']);
        $requestManager = $this->makeAdmin('finance-request-manager@example.com', ['finance.supply-order-payment-requests.manage']);
        $orderViewer = $this->makeAdmin('finance-order-viewer@example.com', ['finance.supply-order-payment-orders.view']);
        $orderManager = $this->makeAdmin('finance-order-manager@example.com', ['finance.supply-order-payment-orders.manage']);
        $orderPayer = $this->makeAdmin('finance-order-payer@example.com', ['finance.supply-order-payment-orders.pay']);

        $invoice = $this->makeInvoice();
        $cancelInvoice = $this->makeInvoice();
        $reason = RejectionReason::create([
            'context' => 'pre_invoice',
            'title' => 'Cancellation reason',
            'is_active' => true,
        ]);
        $cancellation = InvoiceCancellationRequest::create([
            'invoice_id' => $cancelInvoice->id,
            'status' => 'pending',
            'rejection_reason_id' => $reason->id,
            'requested_by' => $preViewer->id,
        ]);
        $credit = Credit::create([
            'invoice_id' => $invoice->id,
            'requested_amount' => 1000,
            'due_date' => now()->addDays(10)->toDateString(),
            'status' => 'signed_document_uploaded',
        ]);
        $payment = InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'role' => 'settlement',
            'amount' => 1000,
            'status' => 'pending',
            'source' => 'invoice_remaining',
            'method' => 'cash',
        ]);
        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $supplyOrder = SupplyOrder::create([
            'warehouse_id' => $warehouse->id,
            'status' => 'ordered',
            'ordered_at' => now(),
        ]);
        $paymentRequest = SupplyOrderRequest::create([
            'supply_order_id' => $supplyOrder->id,
            'status' => 'pending',
            'requested_amount' => 1000,
        ]);
        $paymentOrder = SupplyOrderPaymentOrder::create([
            'supply_order_id' => $supplyOrder->id,
            'supply_order_request_id' => $paymentRequest->id,
            'amount' => 1000,
            'due_date' => now()->addDays(10)->toDateString(),
            'status' => 'pending',
        ]);

        $this->actingAs($preViewer, 'admin-api');
        $this->getJson('/admin/finance/pre-invoices')->assertOk();
        $this->postJson("/admin/finance/pre-invoices/{$invoice->id}/approve")->assertForbidden();

        $this->actingAs($preManager, 'admin-api');
        $this->getJson('/admin/finance/pre-invoices')->assertOk();
        $this->postJson("/admin/finance/pre-invoices/{$invoice->id}/approve")->assertStatus(422);

        $this->actingAs($cancelViewer, 'admin-api');
        $this->getJson('/admin/finance/pre-invoices/cancellation-requests')->assertOk();
        $this->postJson("/admin/finance/pre-invoices/cancellation-requests/{$cancellation->id}/approve", ['cancellation_penalty' => 0])->assertForbidden();

        $this->actingAs($cancelManager, 'admin-api');
        $this->getJson('/admin/finance/pre-invoices/cancellation-requests')->assertOk();
        $this->postJson("/admin/finance/pre-invoices/cancellation-requests/{$cancellation->id}/approve", ['cancellation_penalty' => 0])->assertOk();

        $this->actingAs($debtViewer, 'admin-api');
        $this->getJson('/admin/finance/customer-debts')->assertOk();

        $this->actingAs($budgetViewer, 'admin-api');
        $this->getJson('/admin/finance/coupon-budgets')->assertOk();
        $this->postJson('/admin/finance/coupon-budgets', [])->assertForbidden();

        $this->actingAs($budgetManager, 'admin-api');
        $this->getJson('/admin/finance/coupon-budgets')->assertOk();
        $this->postJson('/admin/finance/coupon-budgets', [])->assertStatus(422);

        $this->actingAs($creditViewer, 'admin-api');
        $this->getJson('/admin/finance/credits')->assertOk();
        $this->postJson("/admin/finance/credits/{$credit->id}/approve", ['approved_amount' => 1000])->assertForbidden();

        $this->actingAs($creditManager, 'admin-api');
        $this->getJson('/admin/finance/credits')->assertOk();
        $this->postJson("/admin/finance/credits/{$credit->id}/approve", ['approved_amount' => 1000])->assertOk();

        $this->actingAs($paymentViewer, 'admin-api');
        $this->getJson('/admin/finance/payments')->assertOk();
        $this->postJson("/admin/finance/payments/{$payment->id}/pay", [])->assertForbidden();

        $this->actingAs($paymentManager, 'admin-api');
        $this->getJson('/admin/finance/payments')->assertOk();
        $this->postJson("/admin/finance/payments/{$payment->id}/pay", [])->assertOk();

        $this->actingAs($requestViewer, 'admin-api');
        $this->getJson('/admin/finance/supply-order-payment-requests')->assertOk();
        $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest->id}/reject", [])->assertForbidden();

        $this->actingAs($requestManager, 'admin-api');
        $this->getJson('/admin/finance/supply-order-payment-requests')->assertOk();
        $this->postJson("/admin/finance/supply-order-payment-requests/{$paymentRequest->id}/reject", [])->assertStatus(422);

        $this->actingAs($orderViewer, 'admin-api');
        $this->getJson('/admin/finance/supply-order-payment-orders')->assertOk();
        $this->postJson("/admin/finance/supply-order-payment-orders/{$paymentOrder->id}/pay", [])->assertForbidden();

        $this->actingAs($orderManager, 'admin-api');
        $this->getJson('/admin/finance/supply-order-payment-orders')->assertOk();
        $this->postJson("/admin/finance/supply-order-payment-orders/{$paymentOrder->id}/pay", [])->assertForbidden();

        $this->actingAs($orderPayer, 'admin-api');
        $this->postJson("/admin/finance/supply-order-payment-orders/{$paymentOrder->id}/pay", [])->assertOk();
    }

    public function test_media_upload_is_open_to_all_admins_and_delete_is_super_admin_only(): void
    {
        $admin = $this->makeAdmin('media-admin@example.com');
        $superAdmin = $this->makeAdmin('media-super@example.com', [], true);

        $this->actingAs($admin, 'admin-api');
        $mediaId = $this->postJson('/admin/media/upload', [
            'file' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
        ])->assertCreated()->json('media.id');

        $this->deleteJson("/admin/media/{$mediaId}")->assertForbidden();

        $this->actingAs($superAdmin, 'admin-api');
        $this->deleteJson("/admin/media/{$mediaId}")->assertOk();
    }
}
