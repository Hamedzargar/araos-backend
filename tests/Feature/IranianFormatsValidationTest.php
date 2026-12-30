<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\InputSource;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class IranianFormatsValidationTest extends TestCase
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

    protected function supplierPayload(array $overrides = []): array
    {
        return array_merge([
            'nature' => 'legal',
            'legal_name' => 'Test Supplier',
            'contact_name' => 'Test Contact',
            'head_office_address' => 'Test Address',
            'contact_mobile' => '09120000000',
            'economic_code' => '222222222',
            'national_id' => '11111111111',
            'landline' => '02112345678',
            'financial_manager_mobile' => '09120000001',
            'bank_accounts' => [[
                'bank_name' => 'Test Bank',
                'account_holder' => 'Test Holder',
                'account_number' => '1234567890',
                'card_number' => '6037991234567890',
                'sheba_number' => 'IR123456789012345678901234',
            ]],
        ], $overrides);
    }

    public function test_admin_phone_accepts_mobile_or_landline_digits_only(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $payload = [
            'first_name' => 'New',
            'last_name' => 'Admin',
            'email' => 'new@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];

        $this->postJson('/admin/admins', $payload + ['phone' => '021-12345678'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');

        $this->postJson('/admin/admins', $payload + ['phone' => '02112345678'])
            ->assertCreated();
    }

    public function test_supplier_create_validates_contact_identity_and_bank_formats(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->supplierPayload([
            'contact_mobile' => '021-1234567',
            'national_id' => '12345',
            'national_code' => '12345678901',
            'economic_code' => '123456789012345',
            'landline' => '021-12345678',
            'financial_manager_mobile' => '0912-0000001',
            'bank_accounts' => [[
                'bank_name' => 'Test Bank',
                'account_holder' => 'Test Holder',
                'account_number' => '1234-567890',
                'card_number' => '6037-991234567890',
                'sheba_number' => 'IR12-3456789012345678901234',
            ]],
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'contact_mobile',
                'national_id',
                'national_code',
                'economic_code',
                'landline',
                'financial_manager_mobile',
                'bank_accounts.0.account_number',
                'bank_accounts.0.card_number',
                'bank_accounts.0.sheba_number',
            ]);

        $this->postJson('/admin/suppliers', $this->supplierPayload())
            ->assertCreated();
    }

    public function test_supplier_phone_and_bank_account_formats(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = Supplier::create([
            'name' => 'Test Supplier',
            'nature' => 'legal',
            'legal_name' => 'Test Supplier',
        ]);

        $this->postJson("/admin/suppliers/{$supplier->id}/phones", [
            'type' => 'fixed',
            'number' => '021-12345678',
            'extension' => '12a',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['number', 'extension']);

        $this->postJson("/admin/suppliers/{$supplier->id}/phones", [
            'type' => 'fixed',
            'number' => '02112345678',
            'extension' => '123',
        ])->assertCreated();

        $this->postJson("/admin/suppliers/{$supplier->id}/bank-accounts", [
            'bank_name' => 'Test Bank',
            'account_holder' => 'Test Holder',
            'account_number' => '1234-567890',
            'card_number' => '603799123456789',
            'sheba_number' => 'IR1234567890123456789012345',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['account_number', 'card_number', 'sheba_number']);

        $this->postJson("/admin/suppliers/{$supplier->id}/bank-accounts", [
            'bank_name' => 'Test Bank',
            'account_holder' => 'Test Holder',
            'account_number' => '1234567890',
            'card_number' => '6037991234567890',
            'sheba_number' => 'IR123456789012345678901234',
        ])->assertCreated();
    }

    public function test_customer_create_validates_national_id_economic_code_postal_and_phone(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/customers', [
            'legal_name' => 'Test Customer',
            'national_id' => '1234567890',
            'economic_code' => '123456789012345',
            'addresses' => [[
                'postal_code' => '12345',
                'phone_number' => '021-12345678',
            ]],
            'relations' => [[
                'phone' => '021-1234567',
            ]],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'national_id',
                'economic_code',
                'addresses.0.postal_code',
                'addresses.0.phone_number',
                'relations.0.phone',
            ]);

        $this->postJson('/admin/customers', [
            'legal_name' => 'Test Customer',
            'national_id' => '12345678901',
            'economic_code' => '1234567890',
            'addresses' => [[
                'postal_code' => '1234567890',
                'phone_number' => '02112345678',
            ]],
            'relations' => [[
                'phone' => '09120000000',
            ]],
        ])->assertOk();
    }

    public function test_lead_create_validates_phone_extension_and_referrer_phone(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $source = InputSource::create(['name' => 'Test Source', 'is_active' => true]);

        $payload = [
            'trade_name' => 'Test Org',
            'organizational_unit' => 'marketing',
            'full_name' => 'Test Person',
            'lead_type' => 'pull',
            'interaction_type' => 'phone',
            'input_source_id' => $source->id,
        ];

        $this->postJson('/admin/leads', $payload + [
            'phone' => '021-12345678',
            'phone_extension' => '12345a',
            'referrer_phone' => '02112345678',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['phone', 'phone_extension', 'referrer_phone']);

        $this->postJson('/admin/leads', $payload + [
            'phone_type' => 'fixed',
            'phone' => '02112345678',
            'phone_extension' => '12345',
            'referrer_phone' => '09120000000',
        ])->assertOk();
    }

    public function test_supply_order_check_national_id_must_be_ten_digits(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');
        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $order = SupplyOrder::create([
            'warehouse_id' => $warehouse->id,
            'status' => 'draft',
        ]);

        $this->putJson("/admin/supply-orders/{$order->id}", ['check_national_id' => '123456789'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('check_national_id');

        $this->putJson("/admin/supply-orders/{$order->id}", ['check_national_id' => '12345678901'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('check_national_id');

        $this->putJson("/admin/supply-orders/{$order->id}", ['check_national_id' => '123456789012'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('check_national_id');

        $this->putJson("/admin/supply-orders/{$order->id}", ['check_national_id' => '1234567890'])
            ->assertOk();
    }
}
