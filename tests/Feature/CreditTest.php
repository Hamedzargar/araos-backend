<?php

namespace Tests\Feature;

use App\Enums\CreditStatus;
use App\Enums\PaymentSource;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Credit;
use App\Models\Customer;
use App\Models\CustomerUser;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Lead;
use App\Models\ProductionSlot;
use App\Models\RejectionReason;
use App\Models\User;
use App\Support\JalaliDate;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CreditTest extends TestCase
{
    use DatabaseMigrations;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Credit',
            'last_name' => 'Admin',
            'email' => 'credit'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makePreInvoice(): Invoice
    {
        $customer = Customer::create(['legal_name' => 'Credit Customer']);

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

        $bundle = Bundle::create([
            'name' => 'Credit Bundle',
            'slug' => 'credit-bundle-'.Str::random(6),
            'bundle_type' => 'odm',
            'assemble_time' => 30,
            'minimum_order_quantity' => 1,
        ]);

        $invoice = Invoice::create([
            'lead_id' => $lead->id,
            'pre_invoice_code' => $lead->pre_invoice_code,
            'customer_id' => $customer->id,
            'customer_user_id' => $customerUser->id,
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

        ProductionSlot::create([
            'date' => now()->toDateString(),
            'shift' => 1,
            'headcount' => 10,
            'status' => 'open',
            'total_capacity' => 4800,
            'critical_capacity' => 1440,
            'consumed_capacity' => 0,
        ]);

        return $invoice->fresh(['items']);
    }

    protected function createCredit(Invoice $invoice, int $amount = 800000): Credit
    {
        $credit = $this->postJson("/admin/pre-invoices/{$invoice->id}/credits", [
            'requested_amount' => $amount,
            'due_date' => JalaliDate::toJalaliDate(now()),
            'sale_note' => 'درخواست اعتبار فروش',
        ])->assertOk()->json('data.credit');

        return Credit::findOrFail($credit['id']);
    }

    protected function confirmAndUpload(Credit $credit): void
    {
        $this->postJson("/admin/credits/{$credit->id}/customer", [
            'customer_name' => 'Credit Customer',
            'customer_phone' => '09120000000',
        ])->assertOk()
            ->assertJsonPath('data.credit.status', 'customer_confirmed');

        $mediaId = $this->postJson('/admin/media/upload', [
            'file' => UploadedFile::fake()->create('signed-credit.pdf', 100, 'application/pdf'),
        ])->assertCreated()->json('media.id');

        $this->postJson("/admin/credits/{$credit->id}/document", [
            'signed_media_id' => $mediaId,
        ])->assertOk()
            ->assertJsonPath('data.credit.status', 'signed_document_uploaded');
    }

    public function test_credit_approval_counts_for_conversion_and_creates_remaining_payment(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makePreInvoice();
        $credit = $this->createCredit($invoice);
        $this->confirmAndUpload($credit);

        $this->postJson("/admin/finance/credits/{$credit->id}/approve", [
            'approved_amount' => 800000,
        ])->assertOk()
            ->assertJsonPath('data.credit.status', 'approved')
            ->assertJsonPath('data.credit.approved_amount', 800000);

        $credit->refresh();
        $invoice->refresh();

        $this->assertSame(CreditStatus::Approved, $credit->status);
        $this->assertNotNull($credit->credit_code);
        $this->assertSame('finance_approved', $invoice->status->value);

        $this->assertDatabaseHas('invoice_payments', [
            'invoice_id' => $invoice->id,
            'source' => PaymentSource::InvoiceRemaining->value,
            'amount' => 200000,
            'status' => 'pending',
        ]);
    }

    public function test_credit_consume_and_finance_payment_queue(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makePreInvoice();
        $credit = $this->createCredit($invoice);
        $this->confirmAndUpload($credit);

        $this->postJson("/admin/finance/credits/{$credit->id}/approve", [
            'approved_amount' => 800000,
        ])->assertOk();

        $this->postJson("/admin/credits/{$credit->id}/consume")
            ->assertOk()
            ->assertJsonPath('data.credit.status', 'consumed');

        $this->getJson('/admin/finance/credits')
            ->assertOk()
            ->assertJsonPath('meta.metrics.approved', 1)
            ->assertJsonPath('meta.metrics.approved_amount', 800000)
            ->assertJsonPath('meta.metrics.total_requested_amount', 800000)
            ->assertJsonPath('meta.metrics.total_approved_amount', 800000)
            ->assertJsonPath('data.0.invoice.pre_invoice_code', $invoice->pre_invoice_code)
            ->assertJsonPath('data.0.invoice.is_invoice', true)
            ->assertJsonPath('data.0.customer.legal_name', 'Credit Customer')
            ->assertJsonPath('data.0.requested_amount', 800000);

        $this->getJson('/admin/finance/payments')
            ->assertOk()
            ->assertJsonPath('meta.metrics.pending', 2)
            ->assertJsonPath('meta.metrics.pending_amount', 1000000)
            ->assertJsonPath('meta.metrics.invoice_remaining_amount', 200000)
            ->assertJsonPath('meta.metrics.credit_amount', 800000)
            ->assertJsonPath('meta.metrics.total_amount', 1000000)
            ->assertJsonFragment(['source' => PaymentSource::InvoiceRemaining->value])
            ->assertJsonFragment(['source' => PaymentSource::Credit->value])
            ->assertJsonPath('data.0.credit_code', $credit->fresh()->credit_code)
            ->assertJsonPath('data.0.paid_amount', 0)
            ->assertJsonPath('data.0.remaining_amount', 800000);

        $creditPayment = InvoicePayment::query()
            ->where('credit_id', $credit->id)
            ->firstOrFail();

        $this->postJson("/admin/finance/payments/{$creditPayment->id}/pay")
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'paid');

        $this->assertSame(CreditStatus::Paid, $credit->fresh()->status);
    }

    public function test_credit_can_be_rejected_with_credit_reason(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $invoice = $this->makePreInvoice();
        $credit = $this->createCredit($invoice);
        $this->confirmAndUpload($credit);

        $reason = RejectionReason::create([
            'context' => 'credit',
            'title' => 'اطلاعات اعتباری ناقص است',
            'is_active' => true,
        ]);

        $this->postJson("/admin/finance/credits/{$credit->id}/reject", [
            'rejection_reason_id' => $reason->id,
            'rejection_notes' => 'مدارک ناقص است.',
        ])->assertOk()
            ->assertJsonPath('data.credit.status', 'rejected');

        $this->assertDatabaseHas('credits', [
            'id' => $credit->id,
            'status' => 'rejected',
            'rejection_reason_id' => $reason->id,
        ]);
    }
}
