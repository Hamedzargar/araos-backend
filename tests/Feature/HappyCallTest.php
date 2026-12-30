<?php

namespace Tests\Feature;

use App\Actions\Crm\ActivateDueHappyCallsAction;
use App\Actions\Crm\CheckCrmReferralEligibilityAction;
use App\Actions\Crm\EnsureHappyCallAction;
use App\Models\Admin;
use App\Models\CrmQualificationQuestion;
use App\Models\Customer;
use App\Models\CustomerDelivery;
use App\Models\CustomerUnitCrmSpecialist;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\User;
use App\Support\AppSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HappyCallTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // sady: تست‌های قبلی رفتار فوری را بررسی می‌کنند؛ تاخیر را صفر می‌گذاریم
        app(AppSettings::class)->set('crm.happy_call_delay_days', 0);
    }

    protected function makeAdmin(string $email, array $permissions = [], ?string $role = null): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);

        if ($role !== null) {
            $roleModel = Role::firstOrCreate([
                'name' => $role,
                'guard_name' => 'admin-api',
            ]);
            $admin->assignRole($roleModel);
        }

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin-api']);
            $admin->givePermissionTo($permission);
        }

        return $admin;
    }

    protected function makeCustomerWithUnit(string $unit = 'marketing'): Customer
    {
        $customer = Customer::create([
            'legal_name' => 'Customer '.Str::random(5),
            'trade_name' => 'Trade '.Str::random(5),
        ]);

        $user = User::create([
            'first_name' => 'Contact',
            'last_name' => 'Person',
            'phone_number' => '09'.random_int(100000000, 999999999),
            'email' => 'contact'.Str::random(5).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $customer->customerUsers()->create([
            'user_id' => $user->id,
            'organizational_unit' => $unit,
            'is_default' => true,
        ]);

        return $customer;
    }

    protected function makeDeliveredInvoice(Customer $customer, string $unit = 'marketing'): Invoice
    {
        $contact = $customer->customerUsers()->where('organizational_unit', $unit)->firstOrFail();

        $lead = $customer->leads()->create([
            'customer_user_id' => $contact->id,
            'stage' => 'funnel_5',
        ]);

        $invoice = Invoice::create([
            'lead_id' => $lead->id,
            'pre_invoice_code' => (string) random_int(100000, 999999),
            'customer_id' => $customer->id,
            'customer_user_id' => $contact->id,
            'status' => 'completed',
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'internal',
            'payment_mode' => 'full',
            'total' => 1000000,
        ]);

        CustomerDelivery::create([
            'invoice_id' => $invoice->id,
            'receiver_name' => 'Receiver',
            'quantity' => 1,
            'delivered_at' => now(),
        ]);

        return $invoice;
    }

    public function test_happy_call_is_auto_assigned_when_customer_unit_has_crm_specialist(): void
    {
        $specialist = $this->makeAdmin('crm-specialist@example.com', ['crm.happy-calls.view'], 'crm-specialist');
        $customer = $this->makeCustomerWithUnit('marketing');

        CustomerUnitCrmSpecialist::create([
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
            'admin_id' => $specialist->id,
            'assigned_at' => now(),
        ]);

        $invoice = $this->makeDeliveredInvoice($customer);
        $happyCall = (new EnsureHappyCallAction)->execute($invoice);

        $this->assertSame($specialist->id, $happyCall->crm_specialist_id);
        $this->assertSame('marketing', $happyCall->organization_unit);
        $this->assertNotNull($happyCall->assigned_at);
    }

    public function test_happy_call_goes_to_manager_list_when_no_crm_specialist_binding(): void
    {
        $customer = $this->makeCustomerWithUnit('marketing');
        $invoice = $this->makeDeliveredInvoice($customer);

        $happyCall = (new EnsureHappyCallAction)->execute($invoice);

        $this->assertNull($happyCall->crm_specialist_id);

        $manager = $this->makeAdmin('crm-manager@example.com', ['crm.happy-calls.view', 'crm.happy-calls.manage'], 'crm-manager');

        $this->actingAs($manager, 'admin-api');
        $ids = collect($this->getJson('/admin/happy-calls/manager?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($happyCall->id));
    }

    public function test_manager_can_assign_specialist_and_binding_is_saved(): void
    {
        $manager = $this->makeAdmin('crm-manager@example.com', ['crm.happy-calls.view', 'crm.happy-calls.manage'], 'crm-manager');
        $specialist = $this->makeAdmin('crm-specialist@example.com', ['crm.happy-calls.view'], 'crm-specialist');
        $notSpecialist = $this->makeAdmin('not-specialist@example.com', ['crm.happy-calls.view'], 'crm-manager');
        $customer = $this->makeCustomerWithUnit('marketing');
        $invoice = $this->makeDeliveredInvoice($customer);
        $happyCall = (new EnsureHappyCallAction)->execute($invoice);

        $this->actingAs($manager, 'admin-api');

        $this->postJson("/admin/happy-calls/{$happyCall->id}/assign", [
            'crm_specialist_id' => $notSpecialist->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('crm_specialist_id');

        $this->postJson("/admin/happy-calls/{$happyCall->id}/assign", [
            'crm_specialist_id' => $specialist->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.crm_specialist.id', $specialist->id);

        $this->assertDatabaseHas('happy_calls', [
            'id' => $happyCall->id,
            'crm_specialist_id' => $specialist->id,
            'assigned_by' => $manager->id,
        ]);

        $this->assertDatabaseHas('customer_unit_crm_specialists', [
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
            'admin_id' => $specialist->id,
        ]);

        // Assigned order is no longer in the manager list.
        $ids = collect($this->getJson('/admin/happy-calls/manager?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertFalse($ids->contains($happyCall->id));
    }

    public function test_specialist_only_sees_own_assigned_calls_and_permissions_are_enforced(): void
    {
        $manager = $this->makeAdmin('crm-manager@example.com', ['crm.happy-calls.view', 'crm.happy-calls.manage'], 'crm-manager');
        $specialistA = $this->makeAdmin('crm-a@example.com', ['crm.happy-calls.view'], 'crm-specialist');
        $specialistB = $this->makeAdmin('crm-b@example.com', ['crm.happy-calls.view'], 'crm-specialist');

        $customer = $this->makeCustomerWithUnit('marketing');
        $invoiceA = $this->makeDeliveredInvoice($customer);
        $invoiceB = $this->makeDeliveredInvoice($customer);

        $callA = (new EnsureHappyCallAction)->execute($invoiceA);
        $callA->update(['crm_specialist_id' => $specialistA->id, 'assigned_at' => now()]);
        $callB = (new EnsureHappyCallAction)->execute($invoiceB);
        $callB->update(['crm_specialist_id' => $specialistB->id, 'assigned_at' => now()]);

        $this->actingAs($specialistA, 'admin-api');

        $ids = collect($this->getJson('/admin/deliveries?status=delivered&only_assigned=1&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($invoiceA->id));
        $this->assertFalse($ids->contains($invoiceB->id));

        $this->getJson('/admin/happy-calls/manager')->assertForbidden();
        $this->postJson("/admin/happy-calls/{$callB->id}/assign", [
            'crm_specialist_id' => $specialistA->id,
        ])->assertForbidden();
    }

    public function test_evaluated_orders_are_hidden_from_happy_call_lists(): void
    {
        $manager = $this->makeAdmin('crm-manager@example.com', ['crm.happy-calls.view', 'crm.happy-calls.manage'], 'crm-manager');
        $customer = $this->makeCustomerWithUnit('marketing');
        $invoice = $this->makeDeliveredInvoice($customer);
        $happyCall = (new EnsureHappyCallAction)->execute($invoice);

        $this->actingAs($manager, 'admin-api');
        $ids = collect($this->getJson('/admin/happy-calls/manager?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($happyCall->id));

        $invoice->update([
            'qualification_completed_at' => now(),
            'qualification_average' => 8.5,
        ]);

        $ids = collect($this->getJson('/admin/happy-calls/manager?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertFalse($ids->contains($happyCall->id));
    }

    public function test_assigned_crm_specialist_can_evaluate_and_unlocks_crm_referral_condition(): void
    {
        $manager = $this->makeAdmin('crm-manager@example.com', ['crm.happy-calls.view', 'crm.happy-calls.manage'], 'crm-manager');
        $specialist = $this->makeAdmin('crm-specialist@example.com', [
            'crm.happy-calls.view',
            'crm.happy-calls.evaluate',
        ], 'crm-specialist');
        $otherSpecialist = $this->makeAdmin('crm-other@example.com', [
            'crm.happy-calls.view',
            'crm.happy-calls.evaluate',
        ], 'crm-specialist');
        $deliverySpecialist = $this->makeAdmin('delivery@example.com', [
            'production.deliveries.view',
            'production.deliveries.manage',
        ], 'delivery-specialist');

        $customer = $this->makeCustomerWithUnit('marketing');
        CustomerUnitCrmSpecialist::create([
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
            'admin_id' => $specialist->id,
            'assigned_at' => now(),
        ]);

        $invoice = $this->makeDeliveredInvoice($customer);
        $happyCall = (new EnsureHappyCallAction)->execute($invoice);
        $this->assertSame($specialist->id, $happyCall->crm_specialist_id);

        $question = CrmQualificationQuestion::create([
            'question' => 'کیفیت محصول چطور بود؟',
            'is_active' => true,
        ]);

        $this->actingAs($specialist, 'admin-api');

        $this->getJson("/admin/deliveries/{$invoice->id}")->assertOk();
        $this->getJson("/admin/deliveries/{$invoice->id}/qualification")
            ->assertOk()
            ->assertJsonPath('data.qualification.completed', false);

        $this->postJson("/admin/deliveries/{$invoice->id}/qualification", [
            'answers' => [[
                'question_id' => $question->id,
                'answer_text' => 'خیلی خوب',
                'score' => 9,
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('data.qualification.completed', true)
            ->assertJsonPath('data.qualification.average', 9);

        $invoice->refresh();
        $this->assertNotNull($invoice->qualification_completed_at);
        $this->assertSame('9.0', (string) $invoice->qualification_average);

        // Completed happy call is listed under the completed evaluation filter.
        $ids = collect($this->getJson('/admin/deliveries?status=delivered&only_assigned=1&qualification_status=completed&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($invoice->id));

        // State 4 CRM referral condition is now satisfied.
        $lead = Lead::create([
            'customer_id' => $customer->id,
            'customer_user_id' => $customer->customerUsers()->where('organizational_unit', 'marketing')->firstOrFail()->id,
            'stage' => 'lead',
        ]);
        $this->assertTrue((new CheckCrmReferralEligibilityAction)->execute($lead)['eligible']);

        // Other CRM specialist cannot access or evaluate this invoice.
        $this->actingAs($otherSpecialist, 'admin-api');
        $this->getJson("/admin/deliveries/{$invoice->id}")->assertForbidden();
        $this->getJson("/admin/deliveries/{$invoice->id}/qualification")->assertForbidden();
        $this->postJson("/admin/deliveries/{$invoice->id}/qualification", [
            'answers' => [[
                'question_id' => $question->id,
                'answer_text' => 'تلاش مجدد',
                'score' => 5,
            ]],
        ])->assertForbidden();

        // CRM manager cannot evaluate unless assigned.
        $this->actingAs($manager, 'admin-api');
        $this->postJson("/admin/deliveries/{$invoice->id}/qualification", [
            'answers' => [[
                'question_id' => $question->id,
                'answer_text' => 'تلاش مدیر',
                'score' => 5,
            ]],
        ])->assertForbidden();

        // Existing delivery permissions still work.
        $this->actingAs($deliverySpecialist, 'admin-api');
        $this->getJson("/admin/deliveries/{$invoice->id}")->assertOk();
        $this->getJson("/admin/deliveries/{$invoice->id}/qualification")->assertOk();
    }

    public function test_happy_call_is_hidden_until_delay_days_and_activated_when_due(): void
    {
        app(AppSettings::class)->set('crm.happy_call_delay_days', 7);

        $manager = $this->makeAdmin('crm-manager@example.com', [
            'crm.happy-calls.view',
            'crm.happy-calls.manage',
        ], 'crm-manager');
        $specialist = $this->makeAdmin('crm-specialist@example.com', [
            'crm.happy-calls.view',
            'crm.happy-calls.evaluate',
        ], 'crm-specialist');

        $customer = $this->makeCustomerWithUnit('marketing');
        CustomerUnitCrmSpecialist::create([
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
            'admin_id' => $specialist->id,
            'assigned_at' => now(),
        ]);

        $invoice = $this->makeDeliveredInvoice($customer);
        $happyCall = (new EnsureHappyCallAction)->execute($invoice);

        $this->assertSame($specialist->id, $happyCall->crm_specialist_id);
        $this->assertNotNull($happyCall->available_at);
        $this->assertTrue($happyCall->available_at->greaterThan(now()->addDays(6)));
        $this->assertNull($happyCall->notified_at);
        $this->assertSame(0, $specialist->notifications()->count());

        // sady: قبل از رسیدن زمان، در لیست‌ها و دسترسی CRM نمایش داده نمی‌شود
        $this->actingAs($specialist, 'admin-api');
        $ids = collect($this->getJson('/admin/deliveries?status=delivered&only_assigned=1&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertFalse($ids->contains($invoice->id));
        $this->getJson("/admin/deliveries/{$invoice->id}")->assertForbidden();
        $this->getJson("/admin/deliveries/{$invoice->id}/qualification")->assertForbidden();

        // sady: هپی‌کال بدون کارشناس هم در لیست مدیر تا موعد نمایش داده نمی‌شود
        $otherCustomer = $this->makeCustomerWithUnit('marketing');
        $otherInvoice = $this->makeDeliveredInvoice($otherCustomer);
        $otherCall = (new EnsureHappyCallAction)->execute($otherInvoice);

        $this->actingAs($manager, 'admin-api');
        $managerIds = collect($this->getJson('/admin/happy-calls/manager?per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertFalse($managerIds->contains($otherCall->id));

        // sady: در موعد، هر دو فعال و نوتیف می‌شوند
        $happyCall->update(['available_at' => now()->subMinute()]);
        $otherCall->update(['available_at' => now()->subMinute()]);

        $this->assertSame(2, (new ActivateDueHappyCallsAction)->execute());
        $this->assertSame(0, (new ActivateDueHappyCallsAction)->execute());

        $this->assertNotNull($happyCall->fresh()->notified_at);
        $this->assertNotNull($otherCall->fresh()->notified_at);

        $this->assertTrue($specialist->notifications()->get()
            ->contains(fn ($n) => ($n->data['context']['happy_call_id'] ?? null) === $happyCall->id));
        $this->assertTrue($manager->notifications()->get()
            ->contains(fn ($n) => ($n->data['context']['happy_call_id'] ?? null) === $otherCall->id));

        $this->actingAs($specialist, 'admin-api');
        $ids = collect($this->getJson('/admin/deliveries?status=delivered&only_assigned=1&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($invoice->id));
        $this->getJson("/admin/deliveries/{$invoice->id}/qualification")
            ->assertOk()
            ->assertJsonPath('data.qualification.completed', false);

        $this->actingAs($manager, 'admin-api');
        $managerIds = collect($this->getJson('/admin/happy-calls/manager?per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertTrue($managerIds->contains($otherCall->id));
    }

    public function test_picker_filters_by_crm_specialist_role(): void
    {
        $actor = $this->makeAdmin('actor@example.com', ['crm.happy-calls.manage'], 'crm-manager');
        $specialist = $this->makeAdmin('crm-specialist@example.com', ['crm.happy-calls.view'], 'crm-specialist');
        $manager = $this->makeAdmin('crm-manager2@example.com', ['crm.happy-calls.manage'], 'crm-manager');

        $this->actingAs($actor, 'admin-api');

        $ids = collect($this->getJson('/admin/admins/picker?crm_role=specialist&per_page=100')->assertOk()->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($specialist->id));
        $this->assertFalse($ids->contains($manager->id));
    }

    public function test_delivery_list_is_scoped_to_assigned_crm_specialist(): void
    {
        $manager = $this->makeAdmin('crm-manager@example.com', [
            'crm.happy-calls.view',
            'crm.happy-calls.manage',
        ], 'crm-manager');
        $specialistA = $this->makeAdmin('crm-a@example.com', [
            'crm.happy-calls.view',
            'crm.happy-calls.evaluate',
        ], 'crm-specialist');
        $specialistB = $this->makeAdmin('crm-b@example.com', [
            'crm.happy-calls.view',
            'crm.happy-calls.evaluate',
        ], 'crm-specialist');
        $deliveryStaff = $this->makeAdmin('delivery@example.com', [
            'production.deliveries.view',
            'production.deliveries.manage',
        ], 'delivery-specialist');

        $customer = $this->makeCustomerWithUnit('marketing');
        $invoiceA = $this->makeDeliveredInvoice($customer);
        $invoiceB = $this->makeDeliveredInvoice($customer);

        $callA = (new EnsureHappyCallAction)->execute($invoiceA);
        $callA->update(['crm_specialist_id' => $specialistA->id, 'assigned_at' => now()]);
        $callB = (new EnsureHappyCallAction)->execute($invoiceB);
        $callB->update(['crm_specialist_id' => $specialistB->id, 'assigned_at' => now()]);

        $this->actingAs($specialistA, 'admin-api');
        $ids = collect($this->getJson('/admin/deliveries?status=delivered&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($invoiceA->id));
        $this->assertFalse($ids->contains($invoiceB->id));

        $this->actingAs($specialistB, 'admin-api');
        $ids = collect($this->getJson('/admin/deliveries?status=delivered&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertFalse($ids->contains($invoiceA->id));
        $this->assertTrue($ids->contains($invoiceB->id));

        $this->actingAs($manager, 'admin-api');
        $this->getJson('/admin/deliveries?status=delivered&per_page=100')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($deliveryStaff, 'admin-api');
        $ids = collect($this->getJson('/admin/deliveries?status=delivered&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($invoiceA->id));
        $this->assertTrue($ids->contains($invoiceB->id));
    }

    public function test_unassigned_delivered_order_is_blocked_from_evaluation_and_stats(): void
    {
        $manager = $this->makeAdmin('crm-manager@example.com', [
            'crm.happy-calls.view',
            'crm.happy-calls.manage',
        ], 'crm-manager');
        $specialist = $this->makeAdmin('crm-specialist@example.com', [
            'crm.happy-calls.view',
            'crm.happy-calls.evaluate',
        ], 'crm-specialist');
        $deliveryStaff = $this->makeAdmin('delivery@example.com', [
            'production.deliveries.view',
            'production.deliveries.manage',
        ], 'delivery-specialist');

        $customer = $this->makeCustomerWithUnit('marketing');
        $invoice = $this->makeDeliveredInvoice($customer);
        $happyCall = (new EnsureHappyCallAction)->execute($invoice);
        $this->assertNull($happyCall->crm_specialist_id);

        CrmQualificationQuestion::create([
            'question' => 'کیفیت محصول چطور بود؟',
            'is_active' => true,
        ]);

        $this->actingAs($deliveryStaff, 'admin-api');
        $ids = collect($this->getJson('/admin/deliveries?status=delivered&only_assigned=1&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertFalse($ids->contains($invoice->id));

        $this->getJson("/admin/deliveries/{$invoice->id}/qualification")
            ->assertStatus(422)
            ->assertJsonValidationErrors('invoice');
        $this->postJson("/admin/deliveries/{$invoice->id}/qualification", [
            'answers' => [[
                'question_id' => CrmQualificationQuestion::first()->id,
                'answer_text' => 'تلاش',
                'score' => 5,
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors('invoice');

        $this->getJson('/admin/deliveries/qualification-stats')
            ->assertOk()
            ->assertJsonPath('data.pending', 0)
            ->assertJsonPath('data.completed', 0)
            ->assertJsonPath('data.total', 0);

        // Manager assigns the order to the specialist.
        $this->actingAs($manager, 'admin-api');
        $this->postJson("/admin/happy-calls/{$happyCall->id}/assign", [
            'crm_specialist_id' => $specialist->id,
        ])->assertOk();

        $this->actingAs($specialist, 'admin-api');
        $this->getJson('/admin/deliveries/qualification-stats')
            ->assertOk()
            ->assertJsonPath('data.pending', 1)
            ->assertJsonPath('data.completed', 0)
            ->assertJsonPath('data.total', 1);

        $ids = collect($this->getJson('/admin/deliveries?status=delivered&only_assigned=1&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($invoice->id));
        $this->getJson("/admin/deliveries/{$invoice->id}/qualification")
            ->assertOk()
            ->assertJsonPath('data.qualification.completed', false);
    }

    public function test_qualification_stats_and_status_filter_count_assigned_orders(): void
    {
        $specialist = $this->makeAdmin('crm-specialist@example.com', [
            'crm.happy-calls.view',
            'crm.happy-calls.evaluate',
        ], 'crm-specialist');

        $customer = $this->makeCustomerWithUnit('marketing');
        $pendingInvoice = $this->makeDeliveredInvoice($customer);
        $completedInvoice = $this->makeDeliveredInvoice($customer);

        $pendingCall = (new EnsureHappyCallAction)->execute($pendingInvoice);
        $pendingCall->update(['crm_specialist_id' => $specialist->id, 'assigned_at' => now()]);
        $completedCall = (new EnsureHappyCallAction)->execute($completedInvoice);
        $completedCall->update(['crm_specialist_id' => $specialist->id, 'assigned_at' => now()]);
        $completedInvoice->update([
            'qualification_completed_at' => now(),
            'qualification_average' => 8.5,
        ]);

        $this->actingAs($specialist, 'admin-api');

        $this->getJson('/admin/deliveries/qualification-stats')
            ->assertOk()
            ->assertJsonPath('data.pending', 1)
            ->assertJsonPath('data.completed', 1)
            ->assertJsonPath('data.total', 2);

        // Regression: the frontend sends boolean true as `only_assigned=true`.
        $pendingIds = collect($this->getJson('/admin/deliveries?status=delivered&only_assigned=true&qualification_status=pending&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertTrue($pendingIds->contains($pendingInvoice->id));
        $this->assertFalse($pendingIds->contains($completedInvoice->id));

        $completedIds = collect($this->getJson('/admin/deliveries?status=delivered&only_assigned=1&qualification_status=completed&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertFalse($completedIds->contains($pendingInvoice->id));
        $this->assertTrue($completedIds->contains($completedInvoice->id));
    }
}
