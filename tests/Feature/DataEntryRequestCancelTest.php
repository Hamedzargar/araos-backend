<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\DataEntryRequest;
use App\Models\Lead;
use App\Models\LeadItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DataEntryRequestCancelTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Data',
            'last_name' => 'Admin',
            'email' => 'data-cancel@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeRequest(): DataEntryRequest
    {
        $lead = Lead::create(['stage' => 'lead']);
        $leadItem = LeadItem::create([
            'lead_id' => $lead->id,
            'type' => 'custom_product',
            'custom_name' => 'Custom Product',
            'quantity' => 10,
            'status' => 'draft',
        ]);

        return DataEntryRequest::create([
            'lead_id' => $lead->id,
            'lead_item_id' => $leadItem->id,
            'name' => 'Custom Product',
            'quantity' => 10,
            'status' => 'pending',
        ]);
    }

    public function test_cancel_data_entry_request_stores_optional_cancellation_notes(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $withNotes = $this->makeRequest();
        $this->postJson("/admin/data-entry-requests/{$withNotes->id}/cancel", [
            'cancellation_notes' => '  no longer needed  ',
        ])->assertOk()
            ->assertJsonPath('data.data_entry_request.status', 'cancelled')
            ->assertJsonPath('data.data_entry_request.cancellation_notes', 'no longer needed');

        $this->assertSame('no longer needed', $withNotes->fresh()->cancellation_notes);

        $withoutNotes = $this->makeRequest();
        $this->postJson("/admin/data-entry-requests/{$withoutNotes->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.data_entry_request.cancellation_notes', null);

        $blank = $this->makeRequest();
        $this->postJson("/admin/data-entry-requests/{$blank->id}/cancel", [
            'cancellation_notes' => '   ',
        ])->assertStatus(422)->assertJsonValidationErrors('cancellation_notes');

        $this->assertSame('pending', $blank->fresh()->status);
    }
}
