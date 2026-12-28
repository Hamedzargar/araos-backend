<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Customer;
use App\Models\InputSource;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Lead;
use App\Models\Note;
use App\Support\JalaliDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Sales',
            'last_name' => 'Expert',
            'email' => 'expert@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeCustomer(): Customer
    {
        return Customer::create([
            'legal_name' => 'Profile Customer',
            'organization_type' => 'سهامی خاص',
            'website' => 'irancell.ir',
        ]);
    }

    protected function makeBundle(): Bundle
    {
        return Bundle::create([
            'name' => 'Yalda Night',
            'slug' => 'yalda-night',
            'sale_description' => 'Managers Health Pack',
        ]);
    }

    protected function makeLead(Customer $customer, Admin $admin, InputSource $source, LeadStage $stage): Lead
    {
        return Lead::create([
            'full_name' => 'Contact Person',
            'organization_name' => $customer->legal_name,
            'phone' => '09120000000',
            'customer_id' => $customer->id,
            'input_source_id' => $source->id,
            'stage' => $stage->value,
            'admin_id' => $admin->id,
        ]);
    }

    protected function makeInvoice(
        Customer $customer,
        Lead $lead,
        Bundle $bundle,
        Admin $admin,
        float $total,
        ?float $score = null,
        ?string $notes = null
    ): Invoice {
        $invoice = Invoice::create([
            'lead_id' => $lead->id,
            'pre_invoice_code' => (string) random_int(100000, 999999),
            'customer_id' => $customer->id,
            'status' => InvoiceStatus::Completed->value,
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'internal',
            'payment_mode' => 'full',
            'total' => $total,
            'qualification_average' => $score,
            'notes' => $notes,
            'created_by' => $admin->id,
        ]);

        InvoiceItem::create([
            'invoice_id' => $invoice->id,
            'bundle_id' => $bundle->id,
            'quantity' => 800,
            'unit_price' => $total / 800,
            'line_total' => $total,
        ]);

        return $invoice;
    }

    public function test_profile_summary_purchases_and_scores(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        $customer = $this->makeCustomer();
        $bundle = $this->makeBundle();
        $source = InputSource::create(['name' => 'Phone Call']);

        $firstLead = $this->makeLead($customer, $admin, $source, LeadStage::Invoiced);
        $invoicedLead = $this->makeLead($customer, $admin, $source, LeadStage::Invoiced);

        $first = $this->makeInvoice($customer, $firstLead, $bundle, $admin, 20_350_000_000, 8.7, 'Great quality');
        $second = $this->makeInvoice($customer, $invoicedLead, $bundle, $admin, 30_000_000_000, 9.1, 'On time');

        $this->getJson("/admin/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('data.organization_type', 'سهامی خاص')
            ->assertJsonPath('data.website', 'irancell.ir')
            ->assertJsonPath('data.profile_stats.total_purchase_amount', 50_350_000_000)
            ->assertJsonPath('data.profile_stats.orders_count', 2)
            ->assertJsonPath('data.profile_stats.satisfaction_score', 8.9)
            ->assertJsonPath('data.profile_stats.loyalty_tier', 'loyal')
            ->assertJsonPath('data.profile_stats.loyalty_label', config('crm.loyalty.tiers.loyal.label'))
            ->assertJsonPath('data.profile_stats.last_purchase_date', JalaliDate::toJalaliDate($second->created_at));

        $this->getJson("/admin/customers/{$customer->id}/profile")
            ->assertOk()
            ->assertJsonPath('data.profile_stats.orders_count', 2);

        $this->getJson("/admin/customers/{$customer->id}/purchases?per_page=5")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.invoice_number', $second->id)
            ->assertJsonPath('data.0.status', InvoiceStatus::Completed->value)
            ->assertJsonPath('data.0.status_label', InvoiceStatus::Completed->label())
            ->assertJsonPath('data.0.amount', 30_000_000_000)
            ->assertJsonPath('data.0.quantity', 800)
            ->assertJsonPath('data.0.sales_expert', 'Sales Expert')
            ->assertJsonPath('data.0.order_title', 'Yalda Night')
            ->assertJsonPath('data.0.order_subtitle', 'Managers Health Pack');

        $this->getJson("/admin/customers/{$customer->id}/scores?per_page=5")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.invoice_id', $second->id)
            ->assertJsonPath('data.0.score', 9.1)
            ->assertJsonPath('data.0.notes', 'On time');
    }

    public function test_purchases_export_csv(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        $customer = $this->makeCustomer();
        $bundle = $this->makeBundle();
        $source = InputSource::create(['name' => 'Phone Call']);
        $lead = $this->makeLead($customer, $admin, $source, LeadStage::Invoiced);
        $invoice = $this->makeInvoice($customer, $lead, $bundle, $admin, 1_000_000, 8.0);

        $response = $this->get("/admin/customers/{$customer->id}/purchases/export?format=csv")
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->assertStringContainsString((string) $invoice->id, $response->streamedContent());
        $this->assertStringContainsString('Yalda Night', $response->streamedContent());
    }

    public function test_active_leads_tab(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        $customer = $this->makeCustomer();
        $source = InputSource::create(['name' => 'Phone Call']);

        $active = $this->makeLead($customer, $admin, $source, LeadStage::Funnel4);
        $this->makeLead($customer, $admin, $source, LeadStage::Cancelled);

        $palette = ['blue', 'green', 'amber', 'purple', 'pink', 'teal'];
        $expectedInputSourceTone = $palette[$source->id % count($palette)];

        $this->getJson("/admin/customers/{$customer->id}/leads?active=1&per_page=5")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('data.0.lead_code', 'LID-'.$active->id)
            ->assertJsonPath('data.0.progress', LeadStage::Funnel4->completionPercent())
            ->assertJsonPath('data.0.status', LeadStage::Funnel4->value)
            ->assertJsonPath('data.0.status_label', LeadStage::Funnel4->label())
            ->assertJsonPath('data.0.expert', 'Sales Expert')
            ->assertJsonPath('data.0.input_source', 'Phone Call')
            ->assertJsonPath('data.0.status_tone', 'amber')
            ->assertJsonPath('data.0.input_source_tone', $expectedInputSourceTone);

        $this->getJson("/admin/customers/{$customer->id}/leads?active=true&per_page=5")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);

        $this->getJson("/admin/customers/{$customer->id}/leads?per_page=5")
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_notes_crud_and_lead_notes_feed(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        $customer = $this->makeCustomer();
        $source = InputSource::create(['name' => 'Phone Call']);
        $lead = $this->makeLead($customer, $admin, $source, LeadStage::Funnel4);

        Note::create([
            'notable_type' => Lead::class,
            'notable_id' => $lead->id,
            'title' => 'Call result',
            'body' => 'Customer asked for a new order.',
            'noted_by' => $admin->id,
        ]);

        $this->getJson("/admin/customers/{$customer->id}/notes")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.source', 'lead_note')
            ->assertJsonPath('data.0.editable', false)
            ->assertJsonPath('data.0.lead_id', $lead->id)
            ->assertJsonPath('data.0.author', 'Sales Expert');

        $created = $this->postJson("/admin/customers/{$customer->id}/notes", [
            'body' => 'Customer wants a follow-up.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.body', 'Customer wants a follow-up.')
            ->assertJsonPath('data.source', 'customer_note')
            ->assertJsonPath('data.editable', true)
            ->assertJsonPath('data.lead_id', null)
            ->assertJsonPath('data.author', 'Sales Expert');

        $noteId = $created->json('data.id');

        $this->putJson("/admin/customers/{$customer->id}/notes/{$noteId}", [
            'body' => 'Updated note.',
        ])
            ->assertOk()
            ->assertJsonPath('data.body', 'Updated note.');

        $this->getJson("/admin/customers/{$customer->id}/notes")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->deleteJson("/admin/customers/{$customer->id}/notes/{$noteId}")
            ->assertNoContent();

        $this->getJson("/admin/customers/{$customer->id}/notes")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.source', 'lead_note');
    }

    public function test_note_cannot_be_updated_through_another_customer(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        $customer = $this->makeCustomer();
        $other = Customer::create(['legal_name' => 'Other Customer']);

        $note = $customer->notes()->create([
            'body' => 'Private note.',
            'created_by' => $admin->id,
        ]);

        $this->putJson("/admin/customers/{$other->id}/notes/{$note->id}", [
            'body' => 'Hijacked.',
        ])->assertNotFound();
    }
}
