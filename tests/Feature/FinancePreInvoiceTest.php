<?php

namespace Tests\Feature;

use App\Actions\PreInvoice\ConvertPreInvoiceIfEligibleAction;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Coupon;
use App\Models\CouponBudget;
use App\Models\Credit;
use App\Models\Customer;
use App\Models\CustomerUser;
use App\Models\CustomerWallet;
use App\Models\Invoice;
use App\Models\InvoiceCancellationRequest;
use App\Models\Lead;
use App\Models\RejectionReason;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\JalaliDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
            'stage' => 'funnel_4',
            'lead_code' => (string) random_int(10000, 99999),
        ]);

        return Invoice::create([
            'lead_id' => $lead->id,
            'pre_invoice_code' => $lead->lead_code,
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
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        $invoice = $this->makeInvoice();
        $payment = $invoice->payments()->create(['role' => 'settlement', 'method' => 'check', 'amount' => 600, 'status' => 'pending']);
        $reason = RejectionReason::create(['context' => 'payment', 'title' => '???? ???????', 'is_active' => true]);

        $response = $this->postJson("/admin/finance/pre-invoices/{$invoice->id}/payments/{$payment->id}/reject", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => '?????',
        ])
            ->assertOk()
            ->assertJsonPath('data.invoice.payments.0.status', 'rejected')
            ->assertJsonPath('data.invoice.payments.0.rejection_reason_id', $reason->id)
            ->assertJsonPath('data.invoice.payments.0.rejection_reason_title', $reason->title)
            ->assertJsonPath('data.invoice.payments.0.rejected_by', $admin->id);

        $this->assertNotNull($response->json('data.invoice.payments.0.rejected_at'));

        $this->assertDatabaseHas('invoice_payments', [
            'id' => $payment->id,
            'status' => 'rejected',
            'rejection_reason_id' => $reason->id,
            'rejection_reason_title' => '???? ???????',
            'rejection_notes' => '?????',
            'rejected_by' => $admin->id,
        ]);

        $this->assertNotNull($payment->fresh()->rejected_at);
    }

    public function test_rejected_payment_is_dead_and_sales_must_add_a_new_one(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        $invoice = $this->makeInvoice();
        $invoice->update(['customer_approved' => true]);

        $rejected = $invoice->payments()->create([
            'role' => 'settlement',
            'method' => 'check',
            'amount' => 600,
            'status' => 'pending',
        ]);
        $reason = RejectionReason::create(['context' => 'payment', 'title' => 'Rejected receipt', 'is_active' => true]);

        $this->postJson("/admin/finance/pre-invoices/{$invoice->id}/payments/{$rejected->id}/reject", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'Invalid receipt',
        ])->assertOk();

        // The rejected payment is dead: the sales list and the payment stage
        // both ask for a new payment.
        $this->getJson('/admin/pre-invoices')
            ->assertOk()
            ->assertJsonPath('data.0.stage', 'payment_rejected')
            ->assertJsonPath('meta.stages.payment_rejected', 1);

        $this->getJson("/admin/pre-invoices/{$invoice->id}")
            ->assertOk()
            ->assertJsonPath('data.invoice.stages.2.key', 'payment')
            ->assertJsonPath('data.invoice.stages.2.state', 'payment_rejected')
            ->assertJsonPath('data.invoice.stages.2.next_action', 'add_payment')
            ->assertJsonPath('data.invoice.tracking.has_rejected_payment', true)
            ->assertJsonPath('data.invoice.tracking.has_registered_payment', false);

        $mediaId = $this->postJson('/admin/media/upload', [
            'file' => UploadedFile::fake()->create('new-receipt.pdf', 100, 'application/pdf'),
        ])->assertCreated()->json('media.id');

        $this->postJson("/admin/pre-invoices/{$invoice->id}/payments", [
            'amount' => 700,
            'method' => 'cash',
            'receipt_media_id' => $mediaId,
        ])->assertOk();

        $newPayment = $invoice->payments()->where('status', 'pending')->firstOrFail();

        // The new payment is active; the old rejected row remains for audit.
        $this->getJson("/admin/pre-invoices/{$invoice->id}")
            ->assertOk()
            ->assertJsonPath('data.invoice.stages.2.state', 'awaiting_finance_approval')
            ->assertJsonPath('data.invoice.tracking.has_rejected_payment', true)
            ->assertJsonPath('data.invoice.tracking.has_registered_payment', true);

        $this->assertSame(2, $invoice->payments()->count());
        $this->assertDatabaseHas('invoice_payments', [
            'id' => $rejected->id,
            'status' => 'rejected',
        ]);

        $this->postJson("/admin/finance/pre-invoices/{$invoice->id}/payments/{$newPayment->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.invoice.status', 'finance_approved');
    }

    public function test_coupon_payment_does_not_count_as_registered_payment(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();
        $invoice->payments()->create([
            'role' => 'settlement',
            'method' => 'coupon',
            'amount' => 200,
            'status' => 'paid',
            'paid_at' => now(),
            'source' => 'coupon',
        ]);

        $this->getJson("/admin/pre-invoices/{$invoice->id}")
            ->assertOk()
            ->assertJsonPath('data.invoice.stages.2.key', 'payment')
            ->assertJsonPath('data.invoice.stages.2.state', 'pending')
            ->assertJsonPath('data.invoice.stages.2.next_action', 'add_payment')
            ->assertJsonPath('data.invoice.stages.2.can_act', true)
            ->assertJsonPath('data.invoice.tracking.has_registered_payment', false);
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

    public function test_exactly_seventy_percent_converts(): void
    {
        $invoice = $this->makeInvoice();
        $invoice->update(['customer_approved' => true]);

        $invoice->payments()->create([
            'role' => 'settlement',
            'method' => 'cash',
            'amount' => 700,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $invoice = $invoice->fresh();

        $this->assertSame(70.0, $invoice->conversionPaidPercent());
        $this->assertTrue($invoice->hasReachedConversionThreshold());
        $this->assertNotNull((new ConvertPreInvoiceIfEligibleAction)->execute($invoice));
        $this->assertSame('finance_approved', $invoice->fresh()->status->value);
    }

    public function test_invoice_level_approve_at_exactly_seventy_percent(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();
        $invoice->update(['customer_approved' => true]);
        $invoice->payments()->create([
            'role' => 'settlement',
            'method' => 'cash',
            'amount' => 700,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $this->postJson("/admin/finance/pre-invoices/{$invoice->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.invoice.status', 'finance_approved');
    }

    public function test_cheque_past_due_requires_finance_decision(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();
        $payment = $invoice->payments()->create([
            'role' => 'settlement',
            'method' => 'check',
            'amount' => 600,
            'status' => 'pending',
            'check_due_date' => now()->subDay()->toDateString(),
        ]);

        $this->getJson('/admin/finance/payments?decision_required=1')
            ->assertOk()
            ->assertJsonPath('data.0.id', $payment->id)
            ->assertJsonPath('data.0.decision_required', true)
            ->assertJsonPath('data.0.allowed_actions', ['mark_paid', 'mark_bounced']);

        $this->postJson("/admin/finance/payments/{$payment->id}/mark-bounced")
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'bounced')
            ->assertJsonPath('data.payment.decision_required', false)
            ->assertJsonPath('data.payment.allowed_actions', ['mark_paid']);

        $this->postJson("/admin/finance/payments/{$payment->id}/mark-paid")
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'paid');
    }

    public function test_credit_past_due_requires_finance_decision(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();
        $payment = $invoice->payments()->create([
            'role' => 'settlement',
            'method' => 'credit',
            'amount' => 600,
            'status' => 'paid',
            'source' => 'credit',
            'due_date' => now()->subDay()->toDateString(),
        ]);

        $this->getJson('/admin/finance/payments?decision_required=1')
            ->assertOk()
            ->assertJsonPath('data.0.id', $payment->id)
            ->assertJsonPath('data.0.decision_required', true)
            ->assertJsonPath('data.0.allowed_actions', ['extend', 'mark_overdue']);

        $this->postJson("/admin/finance/payments/{$payment->id}/extend", [
            'due_date' => JalaliDate::toJalaliDate(now()->addDays(5)),
        ])->assertOk()
            ->assertJsonPath('data.payment.decision_required', false);

        $payment->update(['due_date' => now()->subDay()->toDateString()]);

        $this->postJson("/admin/finance/payments/{$payment->id}/mark-overdue")
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'overdue')
            ->assertJsonPath('data.payment.decision_required', false)
            ->assertJsonPath('data.payment.allowed_actions', []);
    }

    public function test_customer_debt_listing_is_customer_scoped(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();
        $invoice->payments()->create([
            'role' => 'settlement',
            'method' => 'cash',
            'amount' => 400,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $this->getJson('/admin/finance/customer-debts')
            ->assertOk()
            ->assertJsonPath('data.0.customer.id', $invoice->customer_id)
            ->assertJsonPath('data.0.total_debt', 600);

        $this->getJson("/admin/finance/customer-debts/{$invoice->customer_id}")
            ->assertOk()
            ->assertJsonPath('data.customer.id', $invoice->customer_id)
            ->assertJsonPath('data.customer.summary.total_debt', 600)
            ->assertJsonPath('data.customer.orders.0.order_id', $invoice->id)
            ->assertJsonPath('data.customer.orders.0.debt_amount', 600);
    }

    public function test_cancellation_allowed_in_production_and_blocked_from_ready_for_delivery(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'Cancel', 'is_active' => true]);

        // Production: cancellation is allowed (finance-approved request).
        $production = $this->makeInvoice('production');
        $this->postJson("/admin/pre-invoices/{$production->id}/cancel", [
            'rejection_reason_id' => $reason->id,
        ])->assertOk()
            ->assertJsonPath('data.cancellation_request.status', 'pending');

        // Ready for delivery and beyond: cancellation is disabled.
        foreach (['ready_for_delivery', 'completed'] as $status) {
            $invoice = $this->makeInvoice($status);
            $this->postJson("/admin/pre-invoices/{$invoice->id}/cancel", [
                'rejection_reason_id' => $reason->id,
            ])->assertStatus(422)
                ->assertJsonValidationErrors('invoice');
        }
    }

    public function test_cancellation_is_blocked_when_a_payment_needs_decision(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice();
        $invoice->payments()->create([
            'role' => 'settlement',
            'method' => 'check',
            'amount' => 600,
            'status' => 'pending',
            'check_due_date' => now()->subDay()->toDateString(),
        ]);

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'Cancel', 'is_active' => true]);

        $this->postJson("/admin/pre-invoices/{$invoice->id}/cancel", [
            'rejection_reason_id' => $reason->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('invoice');
    }

    public function test_cancellation_cancels_used_coupon_and_credit(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice('finance_approved');

        $budget = CouponBudget::create([
            'year' => 1405,
            'quarter' => 1,
            'amount' => 1000,
            'status' => 'active',
        ]);

        $coupon = Coupon::create([
            'code' => 'CP-CANCEL',
            'amount' => 100,
            'status' => 'used',
            'coupon_budget_id' => $budget->id,
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'used_at' => now(),
        ]);

        $credit = Credit::create([
            'invoice_id' => $invoice->id,
            'requested_amount' => 600,
            'approved_amount' => 600,
            'due_date' => now()->addDays(5)->toDateString(),
            'status' => 'paid',
            'consumed_at' => now(),
            'paid_at' => now(),
        ]);

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'Cancel', 'is_active' => true]);
        $cancellationRequest = $this->postJson("/admin/pre-invoices/{$invoice->id}/cancel", [
            'rejection_reason_id' => $reason->id,
        ])->assertOk()->json('data.cancellation_request');

        $this->postJson("/admin/finance/pre-invoices/cancellation-requests/{$cancellationRequest['id']}/approve", [
            'cancellation_penalty' => 0,
        ])->assertOk();

        $this->assertSame('cancelled', $coupon->fresh()->status->value);
        $this->assertSame($invoice->id, $coupon->fresh()->invoice_id);
        $this->assertNotNull($coupon->fresh()->returned_at);
        $this->assertEquals(1000, $budget->fresh()->availableAmount());
        $this->assertSame('cancelled', $credit->fresh()->status->value);
        $this->assertNotNull($credit->fresh()->cancelled_at);
    }

    public function test_cancellation_penalty_reduces_wallet_refund(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makeInvoice('finance_approved');
        $invoice->payments()->create([
            'role' => 'settlement',
            'method' => 'cash',
            'amount' => 500,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'Cancel', 'is_active' => true]);
        $cancellationRequest = $this->postJson("/admin/pre-invoices/{$invoice->id}/cancel", [
            'rejection_reason_id' => $reason->id,
        ])->assertOk()->json('data.cancellation_request');

        $this->postJson("/admin/finance/pre-invoices/cancellation-requests/{$cancellationRequest['id']}/approve", [
            'cancellation_penalty' => 300,
        ])->assertOk()
            ->assertJsonPath('data.cancellation_request.cancellation_penalty', 300);

        $wallet = CustomerWallet::where('customer_id', $invoice->customer_id)->firstOrFail();
        $this->assertSame(200.0, (float) $wallet->balance);
    }

    public function test_cancellation_request_detail_returns_finance_drawer_data(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        $invoice = $this->makeInvoice('finance_approved');

        $invoice->payments()->create([
            'role' => 'settlement',
            'method' => 'cash',
            'amount' => 500,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $budget = CouponBudget::create([
            'year' => 1405,
            'quarter' => 1,
            'amount' => 1000,
            'status' => 'active',
        ]);

        Coupon::create([
            'code' => 'CP-DETAIL',
            'amount' => 100,
            'status' => 'used',
            'coupon_budget_id' => $budget->id,
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'used_at' => now(),
        ]);

        Credit::create([
            'invoice_id' => $invoice->id,
            'requested_amount' => 600,
            'approved_amount' => 600,
            'due_date' => now()->addDays(5)->toDateString(),
            'status' => 'approved',
        ]);

        $supplier = Supplier::create(['name' => 'Detail Supplier', 'status' => 'approved', 'is_active' => true, 'is_profile_completed' => true]);
        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);

        $inProgress = SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'invoice_id' => $invoice->id,
            'status' => 'ordered',
            'ordered_at' => now(),
        ]);
        $inProgress->stages()->where('key', 'buying')->update([
            'status' => 'done',
            'completed_at' => now(),
        ]);

        SupplyOrder::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'invoice_id' => $invoice->id,
            'status' => 'ordered',
            'ordered_at' => now(),
        ]);

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'Cancel', 'is_active' => true]);

        $requestId = $this->postJson("/admin/pre-invoices/{$invoice->id}/cancel", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'Customer asked to cancel',
        ])->assertOk()->json('data.cancellation_request.id');

        $this->getJson("/admin/finance/pre-invoices/cancellation-requests/{$requestId}")
            ->assertOk()
            ->assertJsonPath('data.cancellation_request.status', 'pending')
            ->assertJsonPath('data.cancellation_request.rejection_reason_title', 'Cancel')
            ->assertJsonPath('data.cancellation_request.rejection_notes', 'Customer asked to cancel')
            ->assertJsonPath('data.cancellation_request.requester.id', $admin->id)
            ->assertJsonPath('data.cancellation_request.invoice.total', 1000)
            ->assertJsonPath('data.cancellation_request.invoice.paid_amount', 500)
            ->assertJsonPath('data.cancellation_request.invoice.coupon_amount', 100)
            ->assertJsonPath('data.cancellation_request.invoice.credit_amount', 600)
            ->assertJsonPath('data.cancellation_request.supply_orders.total', 2)
            ->assertJsonPath('data.cancellation_request.supply_orders.in_progress', 1)
            ->assertJsonPath('data.cancellation_request.refund_preview.refund_amount', 500)
            ->assertJsonPath('data.cancellation_request.customer.legal_name', 'Finance Co');
    }

    public function test_cancellation_requests_support_search_and_multi_status_filters(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $alpha = $this->makeInvoice('finance_approved');
        $alpha->update(['pre_invoice_code' => 'ALPHA']);
        $alpha->customer->update(['legal_name' => 'Alpha Trading', 'trade_name' => 'Alpha']);

        $beta = $this->makeInvoice('finance_approved');
        $beta->update(['pre_invoice_code' => 'BETA']);
        $beta->customer->update(['legal_name' => 'Beta Corp', 'trade_name' => 'Beta']);

        $gamma = $this->makeInvoice('finance_approved');
        $gamma->update(['pre_invoice_code' => 'GAMMA']);
        $gamma->customer->update(['legal_name' => 'Gamma LLC', 'trade_name' => 'Gamma']);

        $pending = InvoiceCancellationRequest::create(['invoice_id' => $alpha->id, 'status' => 'pending']);
        $approved = InvoiceCancellationRequest::create(['invoice_id' => $beta->id, 'status' => 'approved']);
        $rejected = InvoiceCancellationRequest::create(['invoice_id' => $gamma->id, 'status' => 'rejected']);

        $this->getJson('/admin/finance/pre-invoices/cancellation-requests?search=Alpha')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pending->id);

        $this->getJson('/admin/finance/pre-invoices/cancellation-requests?search=Beta')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $approved->id);

        $this->getJson('/admin/finance/pre-invoices/cancellation-requests?search=GAMMA')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $rejected->id);

        $this->getJson("/admin/finance/pre-invoices/cancellation-requests?search={$approved->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $approved->id);

        $this->getJson('/admin/finance/pre-invoices/cancellation-requests?status=done')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/admin/finance/pre-invoices/cancellation-requests?status[]=approved&status[]=rejected')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/admin/finance/pre-invoices/cancellation-requests?status=approved,rejected')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/admin/finance/pre-invoices/cancellation-requests?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pending->id);

        $this->getJson('/admin/finance/pre-invoices/cancellation-requests?status=bogus')
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');
    }

    public function test_approve_cancellation_stores_optional_cancellation_notes(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'Cancel', 'is_active' => true]);

        $invoice = $this->makeInvoice('finance_approved');
        $requestId = $this->postJson("/admin/pre-invoices/{$invoice->id}/cancel", [
            'rejection_reason_id' => $reason->id,
        ])->assertOk()->json('data.cancellation_request.id');

        $this->postJson("/admin/finance/pre-invoices/cancellation-requests/{$requestId}/approve", [
            'cancellation_penalty' => 0,
            'cancellation_notes' => '  approved by finance  ',
        ])->assertOk()
            ->assertJsonPath('data.cancellation_request.cancellation_notes', 'approved by finance');

        $this->assertSame('approved by finance', InvoiceCancellationRequest::find($requestId)->cancellation_notes);

        $this->getJson("/admin/finance/pre-invoices/cancellation-requests/{$requestId}")
            ->assertOk()
            ->assertJsonPath('data.cancellation_request.cancellation_notes', 'approved by finance');

        $invoice2 = $this->makeInvoice('finance_approved');
        $requestId2 = $this->postJson("/admin/pre-invoices/{$invoice2->id}/cancel", [
            'rejection_reason_id' => $reason->id,
        ])->assertOk()->json('data.cancellation_request.id');

        $this->postJson("/admin/finance/pre-invoices/cancellation-requests/{$requestId2}/approve", [
            'cancellation_penalty' => 0,
        ])->assertOk()
            ->assertJsonPath('data.cancellation_request.cancellation_notes', null);

        $invoice3 = $this->makeInvoice('finance_approved');
        $requestId3 = $this->postJson("/admin/pre-invoices/{$invoice3->id}/cancel", [
            'rejection_reason_id' => $reason->id,
        ])->assertOk()->json('data.cancellation_request.id');

        $this->postJson("/admin/finance/pre-invoices/cancellation-requests/{$requestId3}/approve", [
            'cancellation_penalty' => 0,
            'cancellation_notes' => '   ',
        ])->assertStatus(422)->assertJsonValidationErrors('cancellation_notes');

        $this->assertSame('pending', InvoiceCancellationRequest::find($requestId3)->status->value);
    }
}
