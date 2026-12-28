<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\CustomerUnitCrmSpecialist;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MarketingSpecialistLeadsTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(string $email, array $permissions = []): Admin
    {
        $admin = Admin::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => $email,
            'password' => bcrypt('password'),
            'is_active' => true,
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

    protected function makeLead(string $stage, string $unit = 'marketing', ?int $adminId = null): Lead
    {
        $customer = Customer::create(['legal_name' => 'Company '.Str::random(6)]);
        $user = User::create([
            'first_name' => 'Contact',
            'last_name' => 'Person',
            'phone_number' => '09'.random_int(100000000, 999999999),
            'email' => 'contact'.Str::random(6).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $contact = $customer->customerUsers()->create([
            'user_id' => $user->id,
            'organizational_unit' => $unit,
            'is_default' => true,
        ]);

        return Lead::create([
            'customer_id' => $customer->id,
            'customer_user_id' => $contact->id,
            'stage' => $stage,
            'admin_id' => $adminId,
        ]);
    }

    protected function assignProspector(Lead $lead, Admin $admin, bool $released = false, string $unit = 'marketing'): LeadAssignment
    {
        return LeadAssignment::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'customer_user_id' => $lead->customer_user_id,
            'organization_unit' => $unit,
            'admin_id' => $admin->id,
            'role' => 'prospector',
            'stage' => $lead->stage?->value,
            'assigned_at' => now(),
            'released_at' => $released ? now() : null,
            'released_reason' => $released ? 'handoff' : null,
        ]);
    }

    public function test_specialist_sees_all_owned_leads_until_crm_specialist_binding_exists(): void
    {
        $specialist = $this->makeAdmin('specialist@example.com', ['marketing.leads.prospector']);
        $otherSpecialist = $this->makeAdmin('other-specialist@example.com', ['marketing.leads.prospector']);
        $negotiator = $this->makeAdmin('negotiator@example.com');
        $crmSpecialist = $this->makeAdmin('crm@example.com');

        $saleLead = $this->makeLead('funnel_4', 'marketing', $negotiator->id);
        $this->assignProspector($saleLead, $specialist, released: true);

        $activeLead = $this->makeLead('funnel_2_1', 'marketing', $specialist->id);
        $this->assignProspector($activeLead, $specialist);

        $otherLead = $this->makeLead('funnel_4', 'marketing', $negotiator->id);
        $this->assignProspector($otherLead, $otherSpecialist, released: true);

        $this->actingAs($specialist, 'admin-api');

        $ids = collect($this->getJson('/admin/leads?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($saleLead->id));
        $this->assertTrue($ids->contains($activeLead->id));
        $this->assertFalse($ids->contains($otherLead->id));

        $saleRow = collect($this->getJson('/admin/leads?per_page=100')->json('data'))->firstWhere('id', $saleLead->id);
        $this->assertFalse($saleRow['can_manage']);
        $this->assertFalse($saleRow['can_take']);
        $this->assertFalse($saleRow['can_assign']);

        $this->getJson("/admin/leads/{$saleLead->id}")->assertOk();
        $this->putJson("/admin/leads/{$saleLead->id}", ['request_title' => 'Updated'])->assertForbidden();
        $this->postJson("/admin/leads/{$saleLead->id}/advance", [])->assertForbidden();
        $this->postJson("/admin/leads/{$saleLead->id}/notes", ['body' => 'note'])->assertForbidden();

        $this->getJson('/admin/leads/stats')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.funnel_4', 1)
            ->assertJsonPath('data.funnel_2_1', 1);

        // Binding for a different organizational unit must not hide the lead.
        CustomerUnitCrmSpecialist::create([
            'customer_id' => $saleLead->customer_id,
            'organization_unit' => 'sales',
            'admin_id' => $crmSpecialist->id,
            'assigned_at' => now(),
        ]);

        $this->getJson("/admin/leads/{$saleLead->id}")->assertOk();

        // Once the customer + unit CRM specialist is bound, the lead disappears.
        CustomerUnitCrmSpecialist::create([
            'customer_id' => $saleLead->customer_id,
            'organization_unit' => 'marketing',
            'admin_id' => $crmSpecialist->id,
            'assigned_at' => now(),
        ]);

        $ids = collect($this->getJson('/admin/leads?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertFalse($ids->contains($saleLead->id));
        $this->assertTrue($ids->contains($activeLead->id));
        $this->getJson("/admin/leads/{$saleLead->id}")->assertForbidden();
        $this->getJson('/admin/leads/stats')->assertOk()->assertJsonPath('data.total', 1);
    }

    public function test_reassigned_lead_moves_to_new_specialist(): void
    {
        $first = $this->makeAdmin('first@example.com', ['marketing.leads.prospector']);
        $second = $this->makeAdmin('second@example.com', ['marketing.leads.prospector']);

        $lead = $this->makeLead('funnel_2_2', 'marketing', $second->id);
        $this->assignProspector($lead, $first, released: true);
        $this->assignProspector($lead, $second);

        $this->actingAs($first, 'admin-api');
        $ids = collect($this->getJson('/admin/leads?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertFalse($ids->contains($lead->id));
        $this->getJson("/admin/leads/{$lead->id}")->assertForbidden();

        $this->actingAs($second, 'admin-api');
        $ids = collect($this->getJson('/admin/leads?per_page=100')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($lead->id));
        $this->getJson("/admin/leads/{$lead->id}")->assertOk();
    }
}
