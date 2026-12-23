<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\CustomerUser;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CouponTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Coupon',
            'last_name' => 'Admin',
            'email' => 'coupon'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeInvoice(int $total = 1000000000): Invoice
    {
        $customer = Customer::create(['legal_name' => 'Test Customer']);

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
            'status' => 'finance_approved',
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'online',
            'payment_mode' => 'full',
            'items_subtotal' => $total,
            'total' => $total,
        ]);
    }

    protected function createBudget(int $amount = 1000000): array
    {
        return $this->postJson('/admin/finance/coupon-budgets', [
            'year' => 1405,
            'quarter' => 1,
            'amount' => $amount,
            'notes' => 'بودجه آزمایشی',
        ])->assertOk()->json('data.budget');
    }

    public function test_budget_allocation_and_coupon_reservation(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $budget = $this->createBudget();

        $this->postJson('/admin/coupons', [
            'amount' => 200000,
            'coupon_budget_id' => $budget['id'],
        ])->assertOk()
            ->assertJsonPath('data.coupon.status', 'unused')
            ->assertJsonPath('data.coupon.budget.id', $budget['id']);

        $this->getJson('/admin/finance/coupon-budgets/summary?year=1405&quarter=1')
            ->assertOk()
            ->assertJsonPath('data.summary.allocated_budget', 1000000)
            ->assertJsonPath('data.summary.reserved_amount', 200000)
            ->assertJsonPath('data.summary.available_budget', 800000);

        $this->postJson('/admin/coupons', [
            'amount' => 900000,
            'coupon_budget_id' => $budget['id'],
        ])->assertStatus(422)->assertJsonValidationErrors('amount');
    }

    public function test_deleting_unused_coupon_returns_budget_and_frees_code(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $budget = $this->createBudget();

        $coupon = $this->postJson('/admin/coupons', [
            'amount' => 200000,
            'coupon_budget_id' => $budget['id'],
        ])->assertOk()->json('data.coupon');

        $this->deleteJson("/admin/coupons/{$coupon['id']}")
            ->assertOk()
            ->assertJsonPath('data.coupon.status', 'returned');

        $this->getJson('/admin/finance/coupon-budgets/summary?year=1405&quarter=1')
            ->assertOk()
            ->assertJsonPath('data.summary.reserved_amount', 0)
            ->assertJsonPath('data.summary.returned_amount', 200000)
            ->assertJsonPath('data.summary.available_budget', 1000000);

        $recreated = $this->postJson('/admin/coupons', [
            'amount' => 200000,
            'coupon_budget_id' => $budget['id'],
        ])->assertOk()->json('data.coupon');

        $this->assertMatchesRegularExpression('/^[a-z]{2}-[0-9]{5}$/', $recreated['code']);
    }

    public function test_coupon_use_consumes_budget_and_supports_multiple_per_order(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $budget = $this->createBudget();
        $invoice = $this->makeInvoice();

        $first = $this->postJson('/admin/coupons', [
            'amount' => 200000,
            'coupon_budget_id' => $budget['id'],
        ])->assertOk()->json('data.coupon');

        $second = $this->postJson('/admin/coupons', [
            'amount' => 100000,
            'coupon_budget_id' => $budget['id'],
        ])->assertOk()->json('data.coupon');

        $this->postJson("/admin/coupons/{$first['id']}/use", ['invoice_id' => $invoice->id])
            ->assertOk()
            ->assertJsonPath('data.coupon.status', 'used');

        $this->postJson("/admin/coupons/{$second['id']}/use", ['invoice_id' => $invoice->id])
            ->assertOk()
            ->assertJsonPath('data.coupon.status', 'used');

        $this->getJson('/admin/finance/coupon-budgets/summary?year=1405&quarter=1')
            ->assertOk()
            ->assertJsonPath('data.summary.reserved_amount', 0)
            ->assertJsonPath('data.summary.consumed_amount', 300000)
            ->assertJsonPath('data.summary.available_budget', 700000);

        $this->getJson('/admin/finance/coupon-budgets/customers?year=1405&quarter=1')
            ->assertOk()
            ->assertJsonPath('data.0.customer', 'Test Customer')
            ->assertJsonPath('data.0.order_count', 1)
            ->assertJsonPath('data.0.total_order_amount', 1000000000)
            ->assertJsonPath('data.0.discount_received', 300000);
    }

    public function test_shop_manager_can_use_coupon(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $budget = $this->createBudget();
        $invoice = $this->makeInvoice();

        $coupon = $this->postJson('/admin/coupons', [
            'amount' => 200000,
            'coupon_budget_id' => $budget['id'],
        ])->assertOk()->json('data.coupon');

        $shopManager = Admin::create([
            'first_name' => 'Shop',
            'last_name' => 'Manager',
            'email' => 'shop-manager@example.com',
            'password' => bcrypt('password'),
        ]);
        $shopManager->givePermissionTo(Permission::firstOrCreate([
            'name' => 'sales.shop.manage',
            'guard_name' => 'admin-api',
        ]));

        $this->actingAs($shopManager, 'admin-api');

        $this->postJson("/admin/coupons/{$coupon['id']}/use", ['invoice_id' => $invoice->id])
            ->assertOk()
            ->assertJsonPath('data.coupon.status', 'used');
    }

    public function test_finance_report_views_return_their_own_shapes(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $budget = $this->createBudget();
        $invoice = $this->makeInvoice(500000000);

        $coupon = $this->postJson('/admin/coupons', [
            'amount' => 200000,
            'coupon_budget_id' => $budget['id'],
        ])->assertOk()->json('data.coupon');

        $this->postJson("/admin/coupons/{$coupon['id']}/use", ['invoice_id' => $invoice->id])->assertOk();

        $this->getJson('/admin/finance/coupon-budgets/ledger?year=1405&quarter=1')
            ->assertOk()
            ->assertJsonPath('data.0.code', $coupon['code'])
            ->assertJsonPath('data.0.order.id', $invoice->id)
            ->assertJsonPath('data.0.order_amount', 500000000)
            ->assertJsonPath('data.0.discount_amount', 200000)
            ->assertJsonPath('data.0.status', 'used');

        $this->getJson('/admin/finance/coupon-budgets/yearly?year=1405')
            ->assertOk()
            ->assertJsonPath('data.years.0.year', 1405)
            ->assertJsonPath('data.years.0.total_order_amount', 500000000)
            ->assertJsonPath('data.years.0.consumed_amount', 200000)
            ->assertJsonPath('data.years.0.status', 'active');

        $this->getJson('/admin/finance/coupon-budgets/quarterly?year=1405')
            ->assertOk()
            ->assertJsonPath('data.quarters.0.quarter', 1)
            ->assertJsonPath('data.quarters.0.allocated_amount', 1000000)
            ->assertJsonPath('data.quarters.0.consumed_amount', 200000)
            ->assertJsonPath('data.quarters.0.consumption_percent', 20);
    }
}
