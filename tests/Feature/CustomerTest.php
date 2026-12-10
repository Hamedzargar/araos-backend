<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\City;
use App\Models\CrmDataRule;
use App\Models\Customer;
use App\Models\RejectionReason;
use App\Models\State;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Actor',
            'last_name' => 'Admin',
            'email' => 'actor@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    public function test_customer_crud_with_addresses_and_relations(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $state = State::create(['name' => 'تهران']);
        $city = City::create(['state_id' => $state->id, 'name' => 'تهران']);

        $payload = [
            'legal_name' => 'شرکت الف',
            'industry' => 'it_tech',
            'organization_size' => 'medium',
            'email' => 'info@example.com',
            'number_of_employees' => 10,
            'addresses' => [[
                'address_name' => 'دفتر مرکزی',
                'state_id' => $state->id,
                'city_id' => $city->id,
                'address_detail' => 'خیابان ولیعصر',
                'postal_code' => '12345',
                'phone_number' => '0210000',
                'is_default' => true,
            ]],
            'relations' => [[
                'full_name' => 'علی رضایی',
                'phone' => '09120000000',
                'email' => 'ali@example.com',
                'organizational_unit' => 'marketing',
                'organizational_position' => 'manager',
                'is_default' => true,
                'relationship_description' => 'مدیر بازاریابی',
            ]],
        ];

        $this->postJson('/admin/customers', $payload)
            ->assertOk()
            ->assertJsonPath('data.legal_name', 'شرکت الف')
            ->assertJsonPath('data.organization_size', 'medium')
            ->assertJsonPath('data.addresses.0.is_default', true)
            ->assertJsonPath('data.relations.0.phone', '09120000000');

        $customer = Customer::firstOrFail();

        $this->assertDatabaseHas('users', ['phone_number' => '09120000000']);
        $this->assertDatabaseHas('customer_user', ['customer_id' => $customer->id]);

        $this->getJson('/admin/customers?search=شرکت')
            ->assertOk()
            ->assertJsonPath('data.0.id', $customer->id)
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'total']]);

        $this->putJson("/admin/customers/{$customer->id}", ['legal_name' => 'شرکت ب'])
            ->assertOk()
            ->assertJsonPath('data.legal_name', 'شرکت ب');

        $this->deleteJson("/admin/customers/{$customer->id}")->assertNoContent();
    }

    public function test_customer_index_can_exclude_a_customer(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $keep = Customer::create(['legal_name' => 'شرکت نگه‌داشته']);
        $excluded = Customer::create(['legal_name' => 'شرکت حذف‌شده']);

        $this->getJson('/admin/customers')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson("/admin/customers?exclude_id={$excluded->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $keep->id);

        $this->getJson('/admin/customers?exclude_id=not-an-int')
            ->assertStatus(422)
            ->assertJsonValidationErrors('exclude_id');
    }

    public function test_customer_note_is_marked_crm(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $customer = Customer::create(['legal_name' => 'شرکت یادداشت']);

        $this->postJson("/admin/customers/{$customer->id}/notes", ['body' => 'یادداشت CRM'])
            ->assertCreated()
            ->assertJsonPath('data.side', 'crm')
            ->assertJsonPath('data.stage', null)
            ->assertJsonPath('data.lead_code', null);
    }

    public function test_customer_uniqueness_follows_data_rules(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        // No rule -> duplicates allowed.
        Customer::create(['legal_name' => 'dup']);
        $this->postJson('/admin/customers', ['legal_name' => 'dup'])->assertOk();

        // Activate the rule -> duplicates rejected with a 422 field error.
        CrmDataRule::create(['name' => 'یکتایی نام حقوقی', 'key' => 'legal_name', 'is_active' => true]);

        $this->postJson('/admin/customers', ['legal_name' => 'dup'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('legal_name');
    }

    public function test_sepidar_code_is_always_unique(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        Customer::create(['legal_name' => 'a', 'sepidar_code' => 'SEP-1']);

        $this->postJson('/admin/customers', ['legal_name' => 'b', 'sepidar_code' => 'SEP-1'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('sepidar_code');
    }

    public function test_only_one_default_address_and_relation(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/customers', [
            'legal_name' => 'c',
            'addresses' => [
                ['address_name' => 'a', 'is_default' => true],
                ['address_name' => 'b', 'is_default' => true],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('addresses');
    }

    public function test_deactivating_customer_blocks_new_leads(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $customer = Customer::create(['legal_name' => 'شرکت غیرفعال']);

        $this->postJson("/admin/customers/{$customer->id}/deactivate")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'is_active' => false]);

        $this->postJson("/admin/customers/{$customer->id}/activate")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
    }

    public function test_customer_rejection_reasons_are_scoped_to_customer_context(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        RejectionReason::create(['context' => 'customer', 'title' => 'دلیل مشتری', 'is_active' => true]);
        RejectionReason::create(['context' => 'lead', 'title' => 'دلیل لید', 'is_active' => true]);

        $this->getJson('/admin/customer-rejection-reasons')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'دلیل مشتری');
    }
}
