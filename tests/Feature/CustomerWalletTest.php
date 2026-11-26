<?php

namespace Tests\Feature;

use App\Actions\Wallet\CreditCustomerWalletAction;
use App\Actions\Wallet\DebitCustomerWalletAction;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerWalletTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Wallet',
            'last_name' => 'Admin',
            'email' => 'wallet@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeInvoice(Customer $customer): Invoice
    {
        $lead = Lead::create([
            'full_name' => 'Wallet Lead',
            'organization_name' => 'Wallet Org',
            'phone' => '09120000000',
            'customer_id' => $customer->id,
            'stage' => 'pre_invoice',
            'pre_invoice_code' => (string) random_int(10000, 99999),
        ]);

        return Invoice::create([
            'lead_id' => $lead->id,
            'pre_invoice_code' => $lead->pre_invoice_code,
            'customer_id' => $customer->id,
            'status' => 'pre_invoice',
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'internal',
            'payment_mode' => 'full',
            'total' => 1000000,
        ]);
    }

    public function test_wallet_summary_and_ledger(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        $customer = Customer::create(['legal_name' => 'Wallet Customer']);
        $invoice = $this->makeInvoice($customer);

        (new CreditCustomerWalletAction)->execute($customer->id, 500000, $invoice, 'refund', $admin->id);
        (new DebitCustomerWalletAction)->execute($customer->id, 120000, $invoice, 'payment', $admin->id);

        $this->getJson("/admin/customers/{$customer->id}/wallet")
            ->assertOk()
            ->assertJsonPath('data.customer_id', $customer->id)
            ->assertJsonPath('data.balance', 380000)
            ->assertJsonPath('data.total_credit', 500000)
            ->assertJsonPath('data.total_debit', 120000)
            ->assertJsonPath('data.transactions_count', 2);

        $response = $this->getJson("/admin/customers/{$customer->id}/wallet/transactions")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.type', 'debit')
            ->assertJsonPath('data.0.signed_amount', -120000)
            ->assertJsonPath('data.0.balance_after', 380000)
            ->assertJsonPath('data.0.reference.type', 'invoice')
            ->assertJsonPath('data.0.reference.id', $invoice->id)
            ->assertJsonPath('data.0.reference.label', $invoice->pre_invoice_code)
            ->assertJsonPath('data.0.created_by.id', $admin->id)
            ->assertJsonPath('data.1.type', 'credit')
            ->assertJsonPath('data.1.balance_after', 500000);

        $this->assertNotNull($response->json('data.0.created_at'));
    }

    public function test_wallet_ledger_filters_by_type(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        $customer = Customer::create(['legal_name' => 'Filter Customer']);

        (new CreditCustomerWalletAction)->execute($customer->id, 100000, null, null, $admin->id);
        (new DebitCustomerWalletAction)->execute($customer->id, 40000, null, null, $admin->id);

        $this->getJson("/admin/customers/{$customer->id}/wallet/transactions?type=credit")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'credit')
            ->assertJsonPath('data.0.balance_after', 100000);
    }

    public function test_wallet_is_empty_when_customer_has_no_wallet(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $customer = Customer::create(['legal_name' => 'No Wallet']);

        $this->getJson("/admin/customers/{$customer->id}/wallet")
            ->assertOk()
            ->assertJsonPath('data.balance', 0)
            ->assertJsonPath('data.total_credit', 0)
            ->assertJsonPath('data.total_debit', 0)
            ->assertJsonPath('data.transactions_count', 0);

        $this->getJson("/admin/customers/{$customer->id}/wallet/transactions")
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }
}
