<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Product;
use App\Models\SalesMeeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SalePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(string $email, array $permissions = []): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'admin-api',
            ]);
            $admin->givePermissionTo($permission);
        }

        return $admin;
    }

    protected function makeCustomer(): Customer
    {
        return Customer::create(['legal_name' => 'Customer '.Str::random(6)]);
    }

    protected function makeInvoice(string $status, int $createdBy, string $code): Invoice
    {
        $lead = $this->makeLead('funnel_4');

        return Invoice::create([
            'lead_id' => $lead->id,
            'pre_invoice_code' => $code,
            'customer_id' => $lead->customer_id,
            'status' => $status,
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'internal',
            'payment_mode' => 'full',
            'total' => 1000000,
            'created_by' => $createdBy,
        ]);
    }

    protected function makeLead(string $stage, array $overrides = []): Lead
    {
        $customer = $this->makeCustomer();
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

    protected function makeMeeting(Lead $lead, ?int $expertId = null): SalesMeeting
    {
        return SalesMeeting::create([
            'lead_id' => $lead->id,
            'expert_id' => $expertId,
            'status' => 'scheduled',
        ]);
    }

    protected function makeVariation(): Product
    {
        $parent = Product::create(['name' => 'Parent '.Str::random(4), 'slug' => 'parent-'.Str::random(6)]);

        return Product::create([
            'name' => 'Variation '.Str::random(4),
            'slug' => 'variation-'.Str::random(6),
            'parent_id' => $parent->id,
        ]);
    }

    protected function makeInquiry(Product $product): Inquiry
    {
        return Inquiry::create([
            'product_id' => $product->id,
            'request_code' => Inquiry::generateRequestCode(),
            'status' => 'supplier_assignment',
        ]);
    }

    public function test_invoice_and_pre_invoice_permissions_scope_list_and_show(): void
    {
        $ownerA = $this->makeAdmin('owner-a@example.com');
        $ownerB = $this->makeAdmin('owner-b@example.com');
        $preOwn = $this->makeAdmin('pre-own@example.com', ['sales.pre-invoices.manage.own']);
        $invOwn = $this->makeAdmin('inv-own@example.com', ['sales.invoices.manage.own']);

        $preA = $this->makeInvoice('pre_invoice', $preOwn->id, 'PRE-A');
        $preB = $this->makeInvoice('pre_invoice', $ownerB->id, 'PRE-B');
        $invA = $this->makeInvoice('finance_approved', $invOwn->id, 'INV-A');
        $invB = $this->makeInvoice('finance_approved', $ownerB->id, 'INV-B');

        $preViewer = $this->makeAdmin('pre-viewer@example.com', ['sales.pre-invoices.view']);
        $this->actingAs($preViewer, 'admin-api');

        $ids = collect($this->getJson('/admin/pre-invoices?type=pre_invoice&per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($preA->id));
        $this->assertTrue($ids->contains($preB->id));
        $this->assertFalse($ids->contains($invA->id));
        $this->getJson('/admin/pre-invoices?type=invoice')->assertForbidden();
        $this->getJson("/admin/pre-invoices/{$preA->id}")->assertOk();
        $this->getJson("/admin/pre-invoices/{$invA->id}")->assertForbidden();

        $invViewer = $this->makeAdmin('inv-viewer@example.com', ['sales.invoices.view']);
        $this->actingAs($invViewer, 'admin-api');

        $ids = collect($this->getJson('/admin/pre-invoices?type=invoice&per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($invA->id));
        $this->assertTrue($ids->contains($invB->id));
        $this->getJson('/admin/pre-invoices?type=pre_invoice')->assertForbidden();
        $this->getJson("/admin/pre-invoices/{$invA->id}")->assertOk();
        $this->getJson("/admin/pre-invoices/{$preA->id}")->assertForbidden();

        $this->actingAs($preOwn, 'admin-api');

        $ids = collect($this->getJson('/admin/pre-invoices?type=pre_invoice&per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($preA->id));
        $this->assertFalse($ids->contains($preB->id));
        $this->getJson("/admin/pre-invoices/{$preA->id}")->assertOk();
        $this->getJson("/admin/pre-invoices/{$preB->id}")->assertForbidden();
        $this->getJson('/admin/pre-invoices?type=invoice')->assertForbidden();

        $this->actingAs($invOwn, 'admin-api');

        $ids = collect($this->getJson('/admin/pre-invoices?type=invoice&per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($invA->id));
        $this->assertFalse($ids->contains($invB->id));
        $this->getJson("/admin/pre-invoices/{$invA->id}")->assertOk();
        $this->getJson("/admin/pre-invoices/{$invB->id}")->assertForbidden();

        $preManager = $this->makeAdmin('pre-manager@example.com', ['sales.pre-invoices.manage']);
        $this->actingAs($preManager, 'admin-api');
        $this->getJson("/admin/pre-invoices/{$preB->id}")->assertOk();

        $invManager = $this->makeAdmin('inv-manager@example.com', ['sales.invoices.manage']);
        $this->actingAs($invManager, 'admin-api');
        $this->getJson("/admin/pre-invoices/{$invB->id}")->assertOk();
    }

    public function test_pre_invoice_manage_own_and_shop_manage_can_use_checkout_endpoints(): void
    {
        $preOwn = $this->makeAdmin('pre-checkout@example.com', ['sales.pre-invoices.manage.own']);
        $this->actingAs($preOwn, 'admin-api');
        $this->getJson('/admin/pre-invoices/bank-accounts')->assertOk();
        $this->getJson('/admin/pre-invoices/lead?pre_invoice_code=missing')->assertNotFound();

        $shopManager = $this->makeAdmin('shop-manager@example.com', ['sales.shop.manage']);
        $this->actingAs($shopManager, 'admin-api');
        $this->getJson('/admin/pre-invoices/bank-accounts')->assertOk();
        $this->getJson('/admin/pre-invoices/lead?pre_invoice_code=missing')->assertNotFound();

        $shopViewer = $this->makeAdmin('shop-viewer@example.com', ['sales.shop.view']);
        $this->actingAs($shopViewer, 'admin-api');
        $this->getJson('/admin/pre-invoices/bank-accounts')->assertForbidden();
        $this->postJson('/admin/pre-invoices/preview', ['items' => []])->assertUnprocessable();
    }

    public function test_sale_pricing_and_sale_price_inquiry_permissions(): void
    {
        $product = $this->makeVariation();
        $inquiry = $this->makeInquiry($product);

        $pricingViewer = $this->makeAdmin('pricing-viewer@example.com', ['sale-pricing.view']);
        $this->actingAs($pricingViewer, 'admin-api');
        $this->getJson('/admin/sale-pricing/products')->assertOk();
        $this->putJson("/admin/inquiries/{$inquiry->id}/sale-price", ['price_rial' => 1500000])->assertForbidden();

        $pricingManager = $this->makeAdmin('pricing-manager@example.com', ['sale-pricing.manage']);
        $this->actingAs($pricingManager, 'admin-api');
        $this->putJson("/admin/inquiries/{$inquiry->id}/sale-price", ['price_rial' => 1500000])->assertOk();

        $priceViewer = $this->makeAdmin('price-viewer@example.com', ['sales.price-inquiries.view']);
        $this->actingAs($priceViewer, 'admin-api');
        $this->getJson('/admin/sales/products')->assertOk();
        $this->postJson('/admin/sales/price-inquiries', [
            'product_id' => $product->id,
            'quantity' => 10,
            'description' => 'test',
        ])->assertForbidden();

        $priceManager = $this->makeAdmin('price-manager@example.com', ['sales.price-inquiries.manage']);
        $this->actingAs($priceManager, 'admin-api');
        $this->postJson('/admin/sales/price-inquiries', [
            'product_id' => $product->id,
            'quantity' => 10,
            'description' => 'test',
        ])->assertCreated();
    }

    public function test_meeting_negotiator_and_supernegotiator_behavior(): void
    {
        $negotiatorA = $this->makeAdmin('negotiator-a@example.com', ['sales.leads.negotiate']);
        $negotiatorB = $this->makeAdmin('negotiator-b@example.com', ['sales.leads.negotiate']);
        $superNegotiator = $this->makeAdmin('super-negotiator@example.com', ['sales.leads.super-negotiator']);

        $leadA = $this->makeLead('funnel_3');
        $leadB = $this->makeLead('funnel_3');
        $leadC = $this->makeLead('funnel_3');

        $meetingA = $this->makeMeeting($leadA, $negotiatorA->id);
        $meetingB = $this->makeMeeting($leadB, $negotiatorB->id);
        $meetingC = $this->makeMeeting($leadC);

        $this->actingAs($negotiatorA, 'admin-api');

        $response = $this->getJson('/admin/sales-meetings/my')->assertOk();
        $response->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $meetingA->id);
        $row = collect($response->json('data'))->firstWhere('id', $meetingA->id);
        $this->assertFalse($row['can_take']);
        $this->assertFalse($row['can_assign']);
        $this->assertTrue($row['can_manage']);

        $response = $this->getJson('/admin/sales-meetings')->assertOk();
        $response->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $meetingA->id);
        $this->postJson("/admin/sales-meetings/{$meetingA->id}/take")->assertForbidden();
        $this->putJson("/admin/sales-meetings/{$meetingA->id}/assignee", ['assigned_admin_id' => $negotiatorB->id])->assertForbidden();
        $this->postJson("/admin/sales-meetings/{$meetingA->id}/no-show", ['who' => 'customer'])->assertNoContent();
        $this->postJson("/admin/sales-meetings/{$meetingB->id}/no-show", ['who' => 'customer'])->assertForbidden();

        $this->actingAs($superNegotiator, 'admin-api');

        $this->getJson('/admin/sales-meetings/my')->assertOk()->assertJsonCount(0, 'data');

        $response = $this->getJson('/admin/sales-meetings')->assertOk();
        $response->assertJsonCount(2, 'data');
        $rows = collect($response->json('data'))->keyBy('id');
        $this->assertArrayNotHasKey($meetingA->id, $rows->all());
        $this->assertTrue($rows[$meetingB->id]['can_take']);
        $this->assertFalse($rows[$meetingB->id]['can_assign']);
        $this->assertFalse($rows[$meetingB->id]['can_manage']);
        $this->assertTrue($rows[$meetingC->id]['can_take']);
        $this->assertFalse($rows[$meetingC->id]['can_assign']);

        $this->postJson("/admin/sales-meetings/{$meetingB->id}/take")
            ->assertOk()
            ->assertJsonPath('data.expert.id', $superNegotiator->id);
        $this->putJson("/admin/sales-meetings/{$meetingC->id}/assignee", ['assigned_admin_id' => $negotiatorA->id])
            ->assertForbidden();
        $this->postJson("/admin/sales-meetings/{$meetingB->id}/no-show", ['who' => 'customer'])->assertNoContent();
        $this->postJson("/admin/sales-meetings/{$meetingA->id}/no-show", ['who' => 'customer'])->assertForbidden();

        $response = $this->getJson('/admin/sales-meetings/my')->assertOk();
        $response->assertJsonCount(0, 'data');

        $this->postJson("/admin/sales-meetings/{$meetingB->id}/take")->assertForbidden();
        $this->postJson("/admin/sales-meetings/{$meetingB->id}/attend")->assertForbidden();
        $this->postJson("/admin/sales-meetings/{$meetingB->id}/no-show", ['who' => 'customer'])->assertForbidden();

        $actor = $this->makeAdmin('picker@example.com', ['admins.view']);
        $this->actingAs($actor, 'admin-api');
        $ids = collect($this->getJson('/admin/admins?negotiator_permission=negotiator&per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($negotiatorA->id));
        $this->assertTrue($ids->contains($superNegotiator->id));
    }

    public function test_negotiator_picker_excludes_wildcard_system_roles_and_includes_sales_roles(): void
    {
        $makeRole = function (string $name, array $permissions): void {
            foreach ($permissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin-api']);
            }

            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'admin-api']);
            $role->givePermissionTo($permissions);
        };

        $makeRole('sales-specialist', ['sales.leads.negotiate']);
        $makeRole('sales-manager', ['sales.leads.super-negotiator']);
        $makeRole('system-manager', ['sales.leads.negotiate', 'sales.leads.super-negotiator']);
        $makeRole('super-admin', ['sales.leads.negotiate', 'sales.leads.super-negotiator']);

        $salesSpecialist = $this->makeAdmin('sales-specialist-role@example.com');
        $salesSpecialist->assignRole('sales-specialist');
        $salesManager = $this->makeAdmin('sales-manager-role@example.com');
        $salesManager->assignRole('sales-manager');
        $systemManager = $this->makeAdmin('system-manager-role@example.com');
        $systemManager->assignRole('system-manager');
        $superAdmin = $this->makeAdmin('super-admin-role@example.com');
        $superAdmin->assignRole('super-admin');

        $actor = $this->makeAdmin('picker-actor@example.com', ['admins.view']);
        $this->actingAs($actor, 'admin-api');

        $ids = collect($this->getJson('/admin/admins?negotiator_permission=negotiator&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($salesSpecialist->id));
        // sady: مدیر فروش قابل تخصیص به‌عنوان کارشناس فروش نیست
        $this->assertFalse($ids->contains($salesManager->id));
        $this->assertFalse($ids->contains($systemManager->id));
        $this->assertFalse($ids->contains($superAdmin->id));

        // sady: حتی با ارسال مستقیم هم نمی‌توان کاربر مدیر سیستم را به‌عنوان کارشناس فروش تخصیص داد
        $lead = $this->makeLead('cold_pool', ['cold_pool_source' => 'sales']);
        $this->actingAs($salesManager, 'admin-api')
            ->postJson("/admin/leads/{$lead->id}/assign-sales-specialist", [
                'assigned_admin_id' => $systemManager->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('assigned_admin_id');

        // sady: تخصیص لید به خود مدیر فروش هم مسدود است
        $saleLead = $this->makeLead('funnel_3');
        $this->putJson("/admin/leads/{$saleLead->id}/assignee", [
            'assigned_admin_id' => $salesManager->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('assigned_admin_id');
    }

    public function test_sales_manager_role_cannot_access_meeting_cartable_or_take_or_request_leads(): void
    {
        $role = Role::firstOrCreate(['name' => 'sales-manager', 'guard_name' => 'admin-api']);
        $role->syncPermissions([
            Permission::firstOrCreate(['name' => 'sales.leads.super-negotiator', 'guard_name' => 'admin-api']),
        ]);

        $salesManager = $this->makeAdmin('sales-manager-gate@example.com');
        $salesManager->assignRole($role);
        $negotiator = $this->makeAdmin('negotiator-gate@example.com', ['sales.leads.negotiate']);

        $lead = $this->makeLead('funnel_3');
        $meeting = $this->makeMeeting($lead);

        $this->actingAs($salesManager, 'admin-api');

        $this->getJson('/admin/auth/permissions')
            ->assertOk()
            ->assertJsonPath('roles.0', 'sales-manager');

        // sady: کارتابل جلسات فروش و برداشت/درخواست لید فروش بسته است
        $this->getJson('/admin/sales-meetings/my')->assertForbidden();
        $this->getJson('/admin/sales-meetings/stats')->assertForbidden();
        $this->getJson('/admin/sales/request/brief')->assertForbidden();
        $this->postJson('/admin/sales/request')->assertForbidden();
        $this->postJson("/admin/sales-meetings/{$meeting->id}/take")->assertForbidden();

        // sady: can_take=false برای جلسه فروش
        $meetings = collect($this->getJson('/admin/sales-meetings?per_page=100')->assertOk()->json('data'));
        $row = $meetings->firstWhere('id', $meeting->id);
        $this->assertNotNull($row);
        $this->assertFalse($row['can_take']);

        // sady: مدیریت لید و can_assign حفظ می‌شود
        $this->getJson("/admin/leads/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.can_take', false)
            ->assertJsonPath('data.can_assign', true);

        $otherLead = $this->makeLead('funnel_3');
        $this->putJson("/admin/leads/{$otherLead->id}/assignee", ['assigned_admin_id' => $negotiator->id])
            ->assertOk()
            ->assertJsonPath('data.admin_id', $negotiator->id);
    }

    public function test_supernegotiator_lead_listing_and_cold_leads(): void
    {
        $superNegotiator = $this->makeAdmin('super-leads@example.com', ['sales.leads.super-negotiator']);

        $funnel22 = $this->makeLead('funnel_2_2');
        $funnel31 = $this->makeLead('funnel_3');
        $funnel4 = $this->makeLead('funnel_4');
        $cold = $this->makeLead('cold_pool');
        $lead = $this->makeLead('lead');

        $this->actingAs($superNegotiator, 'admin-api');

        $permissions = $this->getJson('/admin/auth/permissions')->assertOk()->json('permissions');
        $this->assertContains('marketing.leads.view', $permissions);

        $ids = collect($this->getJson('/admin/leads?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($funnel31->id));
        $this->assertTrue($ids->contains($funnel4->id));
        $this->assertFalse($ids->contains($cold->id));
        $this->assertFalse($ids->contains($funnel22->id));
        $this->assertFalse($ids->contains($lead->id));

        $this->getJson("/admin/leads/{$funnel31->id}")->assertOk();
        $this->getJson("/admin/leads/{$cold->id}")->assertForbidden();
        $this->getJson("/admin/leads/{$funnel22->id}")->assertForbidden();
        // sady: super-negotiator can manage any sale-stage lead.
        $this->putJson("/admin/leads/{$funnel31->id}", ['request_title' => 'Updated'])->assertOk();
        $this->getJson('/admin/leads/stats')->assertOk();
        $this->getJson('/admin/leads/pool-stats?pool=cold_pool')->assertOk();
        $this->getJson("/admin/leads/{$funnel31->id}/notes")->assertOk();
    }

    public function test_supernegotiator_can_change_negotiator_inside_lead(): void
    {
        $superNegotiator = $this->makeAdmin('super-lead-assign@example.com', ['sales.leads.super-negotiator']);
        $negotiator = $this->makeAdmin('negotiator-lead-assign@example.com', ['sales.leads.negotiate']);
        $other = $this->makeAdmin('other-lead-assign@example.com', ['sales.leads.negotiate']);

        $lead = $this->makeLead('funnel_3', ['admin_id' => $other->id]);
        $meeting = $this->makeMeeting($lead, $other->id);

        $this->actingAs($superNegotiator, 'admin-api');
        $this->putJson("/admin/leads/{$lead->id}/assignee", ['assigned_admin_id' => $negotiator->id])
            ->assertOk()
            ->assertJsonPath('data.admin_id', $negotiator->id)
            ->assertJsonPath('data.can_assign', true);

        $this->assertDatabaseHas('customer_unit_negotiators', [
            'customer_id' => $lead->customer_id,
            'organization_unit' => 'marketing',
            'admin_id' => $negotiator->id,
        ]);
        $this->assertSame($negotiator->id, $meeting->fresh()->expert_id);

        $marketingLead = $this->makeLead('funnel_2_2');
        $this->putJson("/admin/leads/{$marketingLead->id}/assignee", ['assigned_admin_id' => $negotiator->id])
            ->assertForbidden();

        $prospector = $this->makeAdmin('prospector-lead-assign@example.com', ['marketing.leads.prospector']);
        $this->putJson("/admin/leads/{$lead->id}/assignee", ['assigned_admin_id' => $prospector->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('assigned_admin_id');
    }
}
