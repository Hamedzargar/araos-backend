<?php

namespace Tests\Feature;

use App\Actions\Crm\CheckCrmReferralEligibilityAction;
use App\Actions\Crm\EnsureHappyCallAction;
use App\Models\Admin;
use App\Models\CrmQualificationQuestion;
use App\Models\Customer;
use App\Models\CustomerDelivery;
use App\Models\CustomerUnitCrmSpecialist;
use App\Models\CustomerUnitNegotiator;
use App\Models\InputSource;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\User;
use App\Support\AppSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FullFlowScenarioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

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
            $roleModel = Role::firstOrCreate(['name' => $role, 'guard_name' => 'admin-api']);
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

        $lead = Lead::create([
            'customer_id' => $customer->id,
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

    public function test_full_flow_from_delivery_and_crm_add_lead_to_crm_cartable(): void
    {
        $manager = $this->makeAdmin('crm-manager@example.com', [
            'crm.customers.manage',
            'crm.happy-calls.view',
            'crm.happy-calls.manage',
        ], 'crm-manager');

        $specialist = $this->makeAdmin('crm-specialist@example.com', [
            'crm.happy-calls.view',
            'crm.happy-calls.evaluate',
            'crm.leads.cartable.manage.own',
        ], 'crm-specialist');

        $negotiator = $this->makeAdmin('negotiator@example.com', [
            'sales.leads.negotiate',
        ], 'sales-specialist');

        $evaluator = $this->makeAdmin('evaluator@example.com', [
            'marketing.input-requests.view',
            'marketing.input-requests.manage',
        ], 'lead-evaluator');

        $customer = $this->makeCustomerWithUnit('marketing');
        $source = InputSource::firstOrCreate(['name' => 'Source marketing'], ['is_active' => true]);

        CustomerUnitCrmSpecialist::create([
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
            'admin_id' => $specialist->id,
            'assigned_at' => now(),
        ]);

        CustomerUnitNegotiator::create([
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
            'admin_id' => $negotiator->id,
            'assigned_at' => now(),
        ]);

        // 1) Delivered order -> happy call auto-assigned to the CRM specialist.
        $invoice = $this->makeDeliveredInvoice($customer);
        $happyCall = (new EnsureHappyCallAction)->execute($invoice);
        $this->assertSame($specialist->id, $happyCall->crm_specialist_id);

        // 2) CRM specialist evaluates the happy call.
        $question = CrmQualificationQuestion::create([
            'question' => 'کیفیت محصول چطور بود؟',
            'is_active' => true,
        ]);

        $this->actingAs($specialist, 'admin-api');
        $deliveryIds = collect($this->getJson('/admin/deliveries?status=delivered&only_assigned=1&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertTrue($deliveryIds->contains($invoice->id));

        $this->postJson("/admin/deliveries/{$invoice->id}/qualification", [
            'answers' => [[
                'question_id' => $question->id,
                'answer_text' => 'عالی',
                'score' => 10,
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('data.qualification.completed', true);

        // 3) CRM manager creates a new lead for the existing customer + unit.
        $this->actingAs($manager, 'admin-api');
        $leadId = $this->postJson("/admin/customers/{$customer->id}/leads", [
            'organizational_unit' => 'marketing',
            'full_name' => 'New Contact',
            'phone' => '09120000011',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.stage', 'lead')
            ->json('data.id');

        // 4) Evaluator sees the lead in the unified queue and the CRM referral is eligible.
        $this->actingAs($evaluator, 'admin-api');
        $ids = collect($this->getJson('/admin/input-requests?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($leadId));

        $this->getJson("/admin/input-requests/{$leadId}")
            ->assertOk()
            ->assertJsonPath('data.negotiator.id', $negotiator->id)
            ->assertJsonPath('data.crm_referral.eligible', true)
            ->assertJsonPath('data.available_actions.crm_cartable', true);

        $lead = Lead::findOrFail($leadId);
        $this->assertTrue((new CheckCrmReferralEligibilityAction)->execute($lead)['eligible']);

        // 5) Evaluator sends the lead to the CRM cartable.
        $this->postJson("/admin/input-requests/{$leadId}/approve", [
            'action' => 'crm_cartable',
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_2_1')
            ->assertJsonPath('data.crm_specialist_id', $specialist->id)
            ->assertJsonPath('data.admin_id', $specialist->id);

        // 6) Specialist sees the referred lead in their own CRM cartable.
        $this->actingAs($specialist, 'admin-api');
        $cartableIds = collect($this->getJson('/admin/crm/leads/my?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($cartableIds->contains($leadId));
    }
}
