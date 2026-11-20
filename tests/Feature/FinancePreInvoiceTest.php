<?php

namespace Tests\Feature;

use App\Actions\PreInvoice\ConvertPreInvoiceIfEligibleAction;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Customer;
use App\Models\CustomerUser;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\RejectionReason;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FinancePreInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Fin',
            'last_name' => 'Admin',
            'email' => 'fin'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeInvoice(string $status = 'pre_invoice'): Invoice
    {
        $customer = Customer::create(['legal_name' => 'Finance Co']);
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

        return Invoice::create([
            'lead_id' => $lead->id,
            'pre_invoice_code' => $lead->pre_invoice_code,
            'customer_id' => $customer->id,
            'customer_user_id' => $customerUser->id,
            'status' => $status,
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'online',
            'payment_mode' => 'advance',
            'total' => 1000,
        ]);
    }

    public function test_listing_returns_one_row_per_payment_with_order_context(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();

        $invoice->payments()->create(['role' => 'advance', 'method' => 'cash', 'amount' => 400, 'status' => 'paid', 'paid_at' => now()]);
        $invoice->payments()->create(['role' => 'settlement', 'method' => 'check', 'amount' => 600, 'status' => 'pending']);

        $this->getJson('/admin/finance/pre-invoices')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.order_number', $invoice->id)
            ->assertJsonPath('data.0.pre_invoice_code', $invoice->pre_invoice_code)
            ->assertJsonPath('data.0.customer.legal_name', 'Finance Co')
            ->assertJsonPath('data.0.current_payment', 600)
            ->assertJsonPath('data.0.total_paid', 400)
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.status_label', 'در انتظار')
            ->assertJsonPath('data.0.invoice_status', 'pre_invoice');
    }

    public function test_listing_filters_by_payment_and_invoice_status(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice('finance_approved');
        $invoice->payments()->create(['role' => 'advance', 'method' => 'cash', 'amount' => 400, 'status' => 'paid', 'paid_at' => now()]);
        $invoice->payments()->create(['role' => 'settlement', 'method' => 'check', 'amount' => 600, 'status' => 'pending']);

        $this->getJson('/admin/finance/pre-invoices?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'pending');

        $this->getJson('/admin/finance/pre-invoices?invoice_status=pre_invoice')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/admin/finance/pre-invoices?invoice_status=finance_approved')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_listing_includes_manual_wallet_and_credit_payments_but_not_coupon(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();

        $invoice->payments()->create(['role' => 'settlement', 'method' => 'cash', 'amount' => 100, 'status' => 'pending', 'source' => 'manual']);
        $invoice->payments()->create(['role' => 'settlement', 'method' => 'coupon', 'amount' => 200, 'status' => 'paid', 'source' => 'coupon', 'paid_at' => now()]);
        $invoice->payments()->create(['role' => 'settlement', 'method' => 'wallet', 'amount' => 300, 'status' => 'paid', 'source' => 'wallet', 'paid_at' => now()]);
        $invoice->payments()->create(['role' => 'settlement', 'method' => 'credit', 'amount' => 400, 'status' => 'pending', 'source' => 'credit']);

        $sources = collect($this->getJson('/admin/finance/pre-invoices')->assertOk()->json('data'))
            ->pluck('source')
            ->all();

        $this->assertEqualsCanonicalizing(['manual', 'wallet', 'credit'], $sources);

        $this->getJson('/admin/finance/pre-invoices?status=paid')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/admin/finance/pre-invoices?status=pending')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $detailSources = collect(
            $this->getJson("/admin/finance/pre-invoices/{$invoice->id}")
                ->assertOk()
                ->assertJsonCount(3, 'data.invoice.payments')
                ->json('data.invoice.payments'),
        )->pluck('source')->all();

        $this->assertNotContains('coupon', $detailSources);
    }

    public function test_detail_returns_finance_extras(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();
        $bundle = Bundle::create(['name' => 'Yalda Pack', 'slug' => 'yalda-pack']);
        $invoice->items()->create([
            'bundle_id' => $bundle->id,
            'quantity' => 10,
            'unit_price' => 100,
            'line_total' => 1000,
            'delivery_timing' => 'normal',
        ]);

        $invoice->payments()->create(['role' => 'advance', 'method' => 'cash', 'amount' => 400, 'status' => 'paid', 'paid_at' => now()]);
        $invoice->payments()->create(['role' => 'settlement', 'method' => 'check', 'amount' => 600, 'status' => 'pending']);

        $this->getJson("/admin/finance/pre-invoices/{$invoice->id}")
            ->assertOk()
            ->assertJsonPath('data.invoice.id', $invoice->id)
            ->assertJsonPath('data.invoice.order_name', 'Yalda Pack')
            ->assertJsonPath('data.invoice.paid_amount', 400)
            ->assertJsonPath('data.invoice.paid_percent', 40)
            ->assertJsonPath('data.invoice.remaining_amount', 600)
            ->assertJsonPath('data.invoice.current_payment', 600)
            ->assertJsonPath('data.invoice.payments.1.status', 'pending')
            ->assertJsonPath('data.invoice.payments.1.receipt_url', null);
    }

    public function test_approving_a_payment_marks_it_paid(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();
        $payment = $invoice->payments()->create(['role' => 'settlement', 'method' => 'check', 'amount' => 600, 'status' => 'pending']);

        $this->postJson("/admin/finance/pre-invoices/{$invoice->id}/payments/{$payment->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.invoice.payments.0.status', 'paid');

        $this->assertDatabaseHas('invoice_payments', ['id' => $payment->id, 'status' => 'paid']);
    }

    public function test_approving_advances_to_finance_approved_when_threshold_and_flag_met(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();
        $invoice->update(['customer_approved' => true]);
        $invoice->payments()->create(['role' => 'advance', 'method' => 'cash', 'amount' => 400, 'status' => 'paid', 'paid_at' => now()]);
        $settlement = $invoice->payments()->create(['role' => 'settlement', 'method' => 'check', 'amount' => 600, 'status' => 'pending']);

        $this->postJson("/admin/finance/pre-invoices/{$invoice->id}/payments/{$settlement->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.invoice.status', 'finance_approved')
            ->assertJsonPath('data.invoice.paid_amount', 1000);
    }

    public function test_approving_does_not_advance_without_customer_approval(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();
        $invoice->payments()->create(['role' => 'advance', 'method' => 'cash', 'amount' => 400, 'status' => 'paid', 'paid_at' => now()]);
        $settlement = $invoice->payments()->create(['role' => 'settlement', 'method' => 'check', 'amount' => 600, 'status' => 'pending']);

        $this->postJson("/admin/finance/pre-invoices/{$invoice->id}/payments/{$settlement->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.invoice.status', 'pre_invoice')
            ->assertJsonPath('data.invoice.paid_amount', 1000);
    }

    public function test_rejecting_a_payment_marks_it_rejected_with_reason(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();
        $payment = $invoice->payments()->create(['role' => 'settlement', 'method' => 'check', 'amount' => 600, 'status' => 'pending']);
        $reason = RejectionReason::create(['context' => 'payment', 'title' => 'رسید نامعتبر', 'is_active' => true]);

        $this->postJson("/admin/finance/pre-invoices/{$invoice->id}/payments/{$payment->id}/reject", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'توضیح',
        ])
            ->assertOk()
            ->assertJsonPath('data.invoice.payments.0.status', 'rejected');

        $this->assertDatabaseHas('invoice_payments', [
            'id' => $payment->id,
            'status' => 'rejected',
            'rejection_reason_id' => $reason->id,
            'rejection_reason_title' => 'رسید نامعتبر',
            'rejection_notes' => 'توضیح',
        ]);
    }

    public function test_reject_requires_a_payment_context_reason(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();
        $payment = $invoice->payments()->create(['role' => 'settlement', 'method' => 'check', 'amount' => 600, 'status' => 'pending']);
        $wrongContext = RejectionReason::create(['context' => 'lead', 'title' => 'دلیل لید', 'is_active' => true]);

        $this->postJson("/admin/finance/pre-invoices/{$invoice->id}/payments/{$payment->id}/reject", [
            'rejection_reason_id' => $wrongContext->id,
        ])->assertStatus(422);
    }

    public function test_invoice_level_approve_converts_cash_only_order(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();
        $invoice->update(['customer_approved' => true]);
        $invoice->payments()->create(['role' => 'advance', 'method' => 'cash', 'amount' => 1000, 'status' => 'paid', 'paid_at' => now()]);

        $this->postJson("/admin/finance/pre-invoices/{$invoice->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.invoice.status', 'finance_approved');
    }

    public function test_invoice_level_approve_requires_threshold_and_customer_approval(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();
        $invoice->payments()->create(['role' => 'advance', 'method' => 'cash', 'amount' => 400, 'status' => 'paid', 'paid_at' => now()]);

        $this->postJson("/admin/finance/pre-invoices/{$invoice->id}/approve")->assertStatus(422);
    }

    public function test_invoice_level_reject_records_reason(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();
        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'عدم تایید مالی', 'is_active' => true]);

        $this->postJson("/admin/finance/pre-invoices/{$invoice->id}/reject", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'توضیح',
        ])
            ->assertOk()
            ->assertJsonPath('data.invoice.rejection_reason_id', $reason->id)
            ->assertJsonPath('data.invoice.rejection_notes', 'توضیح');

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'rejection_reason_id' => $reason->id,
            'rejection_reason_title' => 'عدم تایید مالی',
            'rejection_notes' => 'توضیح',
        ]);
    }

    public function test_coupon_is_excluded_from_conversion_threshold(): void
    {
        $invoice = $this->makeInvoice();
        $invoice->update(['customer_approved' => true]);

        $invoice->payments()->create(['role' => 'settlement', 'method' => 'coupon', 'amount' => 200, 'status' => 'paid', 'source' => 'coupon', 'paid_at' => now()]);
        $invoice->payments()->create(['role' => 'settlement', 'method' => 'cash', 'amount' => 500, 'status' => 'paid', 'paid_at' => now()]);

        $this->assertSame(800.0, $invoice->conversionBaseAmount());
        $this->assertSame(500.0, $invoice->conversionPaidAmount());
        $this->assertNull((new ConvertPreInvoiceIfEligibleAction)->execute($invoice->fresh()));

        $invoice->payments()->create(['role' => 'settlement', 'method' => 'cash', 'amount' => 60, 'status' => 'paid', 'paid_at' => now()]);

        $this->assertSame(560.0, $invoice->fresh()->conversionPaidAmount());
        $this->assertNotNull((new ConvertPreInvoiceIfEligibleAction)->execute($invoice->fresh()));
    }
}
