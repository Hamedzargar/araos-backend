<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\SalesMeetingStatus;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\CustomerUnitNegotiator;
use App\Models\CustomerUser;
use App\Models\InputSource;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\SalesMeeting;
use App\Models\User;
use App\Support\NotificationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecondLeadTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(string $email, array $permissions = []): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin-api']);
            $admin->givePermissionTo($permission);
        }

        return $admin;
    }

    protected function makeCustomer(string $name = 'Existing Customer'): Customer
    {
        return Customer::create(['legal_name' => $name, 'trade_name' => $name]);
    }

    protected function makeContact(Customer $customer, string $unit = 'hr'): CustomerUser
    {
        $user = User::create([
            'first_name' => 'Contact',
            'last_name' => 'Person',
            'phone_number' => '09'.random_int(100000000, 999999999),
            'email' => 'contact'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        return $customer->customerUsers()->create([
            'user_id' => $user->id,
            'organizational_unit' => $unit,
            'organizational_position' => 'manager',
            'is_default' => true,
        ]);
    }

    protected function makeLead(Customer $customer, CustomerUser $contact, string $stage = 'funnel_2_1'): Lead
    {
        return Lead::create([
            'customer_id' => $customer->id,
            'customer_user_id' => $contact->id,
            'stage' => $stage,
            'is_second_lead' => true,
            'customer_locked' => true,
        ]);
    }

    protected function assignProspector(Lead $lead, Admin $admin, ?string $releasedReason = null): LeadAssignment
    {
        return LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => $lead->customerUser?->organizational_unit ?? 'hr',
            'admin_id' => $admin->id,
            'role' => 'prospector',
            'stage' => $lead->stage?->value,
            'assigned_at' => now(),
            'released_at' => $releasedReason !== null ? now() : null,
            'released_reason' => $releasedReason,
        ]);
    }

    protected function makeInvoice(Lead $lead, Admin $admin, InvoiceStatus $status): Invoice
    {
        return Invoice::create([
            'lead_id' => $lead->id,
            'pre_invoice_code' => (string) random_int(100000, 999999),
            'customer_id' => $lead->customer_id,
            'status' => $status->value,
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'internal',
            'payment_mode' => 'full',
            'total' => 1000000,
            'created_by' => $admin->id,
        ]);
    }

    public function test_crm_add_lead_creates_a_second_lead(): void
    {
        $this->actingAs($this->makeAdmin('crm@example.com', ['crm.customers.manage']), 'admin-api');

        $customer = $this->makeCustomer();
        $source = InputSource::create(['name' => 'Source', 'is_active' => true]);

        $this->postJson("/admin/customers/{$customer->id}/leads", [
            'organizational_unit' => 'hr',
            'full_name' => 'New Contact',
            'phone' => '09120000000',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.is_second_lead', true)
            ->assertJsonPath('data.customer_locked', true);

        $this->assertDatabaseHas('leads', [
            'customer_id' => $customer->id,
            'is_second_lead' => true,
            'customer_locked' => true,
        ]);
    }

    public function test_crm_add_lead_requires_customers_manage_not_leads_manage(): void
    {
        $customer = $this->makeCustomer();
        $source = InputSource::create(['name' => 'Source', 'is_active' => true]);
        $payload = [
            'organizational_unit' => 'hr',
            'full_name' => 'New Contact',
            'phone' => '09120000000',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ];

        $makeScopedAdmin = function (string $email, string $permission): Admin {
            $admin = Admin::create([
                'first_name' => 'Test',
                'last_name' => 'Admin',
                'email' => $email,
                'password' => bcrypt('password'),
            ]);
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin-api']);
            $admin->givePermissionTo($permission);

            return $admin;
        };

        $this->actingAs($makeScopedAdmin('crm-leads@example.com', 'crm.leads.manage'), 'admin-api');
        $this->postJson("/admin/customers/{$customer->id}/leads", $payload)->assertForbidden();

        $this->actingAs($makeScopedAdmin('crm-customers@example.com', 'crm.customers.manage'), 'admin-api');
        $this->getJson("/admin/customers/{$customer->id}/units-with-negotiator")->assertOk();
        $this->postJson("/admin/customers/{$customer->id}/leads", $payload)->assertCreated();
    }

    public function test_crm_second_lead_is_not_listed_in_marketing_input_requests(): void
    {
        $this->actingAs($this->makeAdmin('crm@example.com', ['crm.customers.manage', 'crm.leads.manage', 'crm.leads.view', 'marketing.leads.view']), 'admin-api');

        $customer = $this->makeCustomer();
        $source = InputSource::create(['name' => 'Source', 'is_active' => true]);

        $this->postJson("/admin/customers/{$customer->id}/leads", [
            'organizational_unit' => 'hr',
            'full_name' => 'New Contact',
            'phone' => '09120000000',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ])->assertCreated();

        $lead = Lead::latest('id')->firstOrFail();

        $inputRequests = $this->getJson('/admin/input-requests')->assertOk();
        $inputRequestIds = collect($inputRequests->json('data'))->pluck('id')->all();
        $this->assertNotContains($lead->id, $inputRequestIds);

        $this->getJson("/admin/input-requests/{$lead->id}")->assertNotFound();

        $this->getJson('/admin/crm/second-leads')
            ->assertOk()
            ->assertJsonFragment(['id' => $lead->id]);
    }

    public function test_second_lead_evaluation_binds_negotiator_and_starts_at_funnel_2_1(): void
    {
        app(NotificationSettings::class)->update('lead_evaluated', true);

        $crm = $this->makeAdmin('crm@example.com', ['crm.leads.manage', 'marketing.leads.prospector']);
        $prospector = $this->makeAdmin('prospector@example.com', ['marketing.leads.prospector']);
        $negotiator = $this->makeAdmin('negotiator@example.com', ['sales.leads.negotiate']);

        $customer = $this->makeCustomer();
        $contact = $this->makeContact($customer);
        $lead = $this->makeLead($customer, $contact, 'lead');

        $this->actingAs($crm, 'admin-api');

        $this->postJson("/admin/crm/second-leads/{$lead->id}/evaluate", [
            'prospector_id' => $prospector->id,
            'negotiator_id' => $negotiator->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_2_1')
            ->assertJsonPath('data.admin_id', $prospector->id);

        $this->assertDatabaseHas('customer_unit_negotiators', [
            'customer_id' => $customer->id,
            'organization_unit' => 'hr',
            'admin_id' => $negotiator->id,
        ]);

        $this->assertDatabaseHas('lead_assignments', [
            'lead_id' => $lead->id,
            'role' => 'prospector',
            'admin_id' => $prospector->id,
        ]);

        $note = $lead->notes()->firstOrFail();
        $this->assertSame('evaluation', $note->stage);
        $this->assertSame('marketing', $note->side);
        $this->assertStringContainsString('پذیرفته شد', $note->body);

        $notification = $prospector->notifications()->firstOrFail();
        $this->assertSame('accepted', $notification->data['context']['result']);
        $this->assertSame($lead->id, $notification->data['context']['lead_id']);
        $this->assertSame($crm->id, $notification->data['context']['evaluator_id']);
        $this->assertStringContainsString('به شما تخصیص یافت', $notification->data['body']);
    }

    public function test_second_lead_brief_lists_prospectors_and_negotiators(): void
    {
        $crm = $this->makeAdmin('crm@example.com', ['crm.leads.view']);
        $this->makeAdmin('prospector@example.com', ['marketing.leads.prospector']);
        $this->makeAdmin('negotiator@example.com', ['sales.leads.negotiate']);

        $customer = $this->makeCustomer();
        $contact = $this->makeContact($customer);
        $lead = $this->makeLead($customer, $contact, 'lead');

        $this->actingAs($crm, 'admin-api');

        $this->getJson("/admin/crm/second-leads/{$lead->id}/brief")
            ->assertOk()
            ->assertJsonCount(1, 'data.brief.prospectors')
            ->assertJsonCount(1, 'data.brief.negotiators')
            ->assertJsonStructure([
                'data' => [
                    'brief' => [
                        'prospectors' => [[
                            'id', 'full_name', 'completed_leads',
                            'customer_history' => ['leads', 'completed_leads', 'last_activity_at'],
                        ]],
                        'negotiators' => [[
                            'id', 'full_name', 'meetings', 'pre_invoices', 'sales',
                            'customer_history' => ['meetings', 'pre_invoices', 'sales', 'last_activity_at'],
                        ]],
                    ],
                ],
            ]);
    }

    public function test_second_lead_brief_reports_global_and_customer_scoped_stats(): void
    {
        $crm = $this->makeAdmin('crm@example.com', ['crm.leads.view']);
        $prospector = $this->makeAdmin('prospector@example.com', ['marketing.leads.prospector']);
        $negotiator = $this->makeAdmin('negotiator@example.com', ['sales.leads.negotiate']);

        $current = $this->makeCustomer('Current Co');
        $other = $this->makeCustomer('Other Co');
        $currentContact = $this->makeContact($current);
        $otherContact = $this->makeContact($other);

        $currentLead1 = $this->makeLead($current, $currentContact, 'funnel_3_1');
        $currentLead2 = $this->makeLead($current, $currentContact, 'funnel_2_1');
        $otherLead1 = $this->makeLead($other, $otherContact, 'funnel_3_1');

        $this->assignProspector($currentLead1, $prospector, 'handoff');
        $this->assignProspector($currentLead2, $prospector);
        $this->assignProspector($otherLead1, $prospector, 'handoff');

        SalesMeeting::create([
            'lead_id' => $currentLead1->id,
            'expert_id' => $negotiator->id,
            'status' => SalesMeetingStatus::Completed->value,
        ]);
        SalesMeeting::create([
            'lead_id' => $otherLead1->id,
            'expert_id' => $negotiator->id,
            'status' => SalesMeetingStatus::Completed->value,
        ]);

        $this->makeInvoice($currentLead1, $negotiator, InvoiceStatus::PreInvoice);
        $this->makeInvoice($otherLead1, $negotiator, InvoiceStatus::PreInvoice);
        $this->makeInvoice($currentLead2, $negotiator, InvoiceStatus::Completed);

        $secondLead = $this->makeLead($current, $currentContact, 'lead');

        $this->actingAs($crm, 'admin-api');

        $this->getJson("/admin/crm/second-leads/{$secondLead->id}/brief")
            ->assertOk()
            ->assertJsonPath('data.brief.prospectors.0.completed_leads', 2)
            ->assertJsonPath('data.brief.prospectors.0.customer_history.leads', 2)
            ->assertJsonPath('data.brief.prospectors.0.customer_history.completed_leads', 1)
            ->assertJsonPath('data.brief.negotiators.0.meetings', 2)
            ->assertJsonPath('data.brief.negotiators.0.pre_invoices', 2)
            ->assertJsonPath('data.brief.negotiators.0.sales', 1)
            ->assertJsonPath('data.brief.negotiators.0.customer_history.meetings', 1)
            ->assertJsonPath('data.brief.negotiators.0.customer_history.pre_invoices', 1)
            ->assertJsonPath('data.brief.negotiators.0.customer_history.sales', 1);
    }

    public function test_handoff_assigns_bound_negotiator_and_meeting_expert(): void
    {
        $prospector = $this->makeAdmin('prospector@example.com', ['marketing.leads.prospector']);
        $negotiator = $this->makeAdmin('negotiator@example.com', ['sales.leads.negotiate']);

        $customer = $this->makeCustomer();
        $contact = $this->makeContact($customer);
        $lead = $this->makeLead($customer, $contact, 'funnel_2_2');
        $lead->update(['admin_id' => $prospector->id]);

        CustomerUnitNegotiator::create([
            'customer_id' => $customer->id,
            'organization_unit' => 'hr',
            'admin_id' => $negotiator->id,
            'assigned_at' => now(),
        ]);

        $this->actingAs($prospector, 'admin-api');

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'connection_type' => 'customer_site',
            'customer_site_suggested_date' => '1405/02/05',
            'customer_site_suggested_time' => '11:00',
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_3_1')
            ->assertJsonPath('data.admin_id', $negotiator->id);

        $meeting = $lead->salesMeetings()->firstOrFail();
        $this->assertSame($negotiator->id, $meeting->expert_id);
    }

    public function test_marketing_create_detects_second_lead(): void
    {
        $this->actingAs($this->makeAdmin('marketing@example.com', ['marketing.leads.manage']), 'admin-api');

        $customer = $this->makeCustomer('Acme');
        $negotiator = $this->makeAdmin('negotiator@example.com', ['sales.leads.negotiate']);

        CustomerUnitNegotiator::create([
            'customer_id' => $customer->id,
            'organization_unit' => 'hr',
            'admin_id' => $negotiator->id,
            'assigned_at' => now(),
        ]);

        $source = InputSource::create(['name' => 'Source', 'is_active' => true]);

        $this->postJson('/admin/leads', [
            'trade_name' => 'Acme',
            'organizational_unit' => 'hr',
            'full_name' => 'Contact',
            'phone' => '09120000000',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_second_lead', true);

        $this->assertDatabaseHas('leads', [
            'customer_id' => $customer->id,
            'is_second_lead' => true,
        ]);
    }

    public function test_marketing_create_with_existing_customer_name_is_detected_in_evaluation(): void
    {
        $this->actingAs($this->makeAdmin('marketing@example.com', ['marketing.leads.manage', 'marketing.leads.view']), 'admin-api');

        $existing = $this->makeCustomer('Acme');
        $source = InputSource::create(['name' => 'Source', 'is_active' => true]);

        $this->postJson('/admin/leads', [
            'trade_name' => 'Acme',
            'organizational_unit' => 'marketing',
            'full_name' => 'New Contact',
            'phone' => '09120000000',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_second_lead', false)
            ->assertJsonPath('data.customer_locked', false);

        $lead = Lead::latest('id')->firstOrFail();

        $this->assertNotSame($existing->id, $lead->customer_id);

        $response = $this->getJson("/admin/input-requests/{$lead->id}")->assertOk();

        $similarIds = collect($response->json('data.similar_customers'))->pluck('customer.id')->all();
        $this->assertContains($existing->id, $similarIds);
    }

    public function test_locked_customer_funnel_1_1_advance_skips_customer_fields(): void
    {
        $this->actingAs($admin = $this->makeAdmin('marketing@example.com', ['marketing.leads.manage']), 'admin-api');

        $customer = $this->makeCustomer('Acme');
        $customer->update(['industry' => 'it_tech']);

        $contact = $this->makeContact($customer);
        $lead = $this->makeLead($customer, $contact, 'funnel_1_1');
        $lead->update(['admin_id' => $admin->id]);

        $this->postJson("/admin/leads/{$lead->id}/advance", [
            'phone' => '09120000000',
            'organizational_position' => 'manager',
        ])
            ->assertOk()
            ->assertJsonPath('data.stage', 'funnel_2_1');

        $customer->refresh();
        $this->assertSame('it_tech', $customer->industry);
    }

    public function test_evaluation_assigning_existing_customer_locks_it(): void
    {
        $this->actingAs($this->makeAdmin('crm@example.com', ['marketing.input-requests.manage']), 'admin-api');

        $existing = $this->makeCustomer('Existing Co');
        $source = InputSource::create(['name' => 'Source', 'is_active' => true]);

        $this->postJson('/admin/leads', [
            'trade_name' => 'Brand New Co',
            'organizational_unit' => 'marketing',
            'full_name' => 'Contact',
            'phone' => '09120000000',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ])->assertOk();

        $lead = Lead::latest('id')->firstOrFail();

        $this->postJson("/admin/input-requests/{$lead->id}/approve", [
            'pool' => 'second_pool',
            'existing_customer_id' => $existing->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.customer_id', $existing->id)
            ->assertJsonPath('data.customer_locked', true);

        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'customer_id' => $existing->id,
            'customer_locked' => true,
        ]);
    }
}
