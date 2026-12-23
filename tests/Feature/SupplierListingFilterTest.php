<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Supplier;
use App\Models\SupplierCategory;
use App\Models\SupplierWorkArea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SupplierListingFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(string $email = 'actor@example.com'): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Actor',
            'last_name' => 'Admin',
            'email' => $email,
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeSupplyOfficer(): Admin
    {
        $officer = Admin::create([
            'first_name' => 'Supply',
            'last_name' => 'Officer',
            'email' => 'officer@example.com',
            'password' => bcrypt('password'),
        ]);

        $officer->givePermissionTo(Permission::firstOrCreate([
            'name' => 'supply.officer',
            'guard_name' => 'admin-api',
        ]));

        return $officer;
    }

    protected function makeSupplier(array $attributes = []): Supplier
    {
        return Supplier::create(array_merge([
            'name' => 'Supplier',
            'status' => 'approved',
            'is_active' => true,
            'is_profile_completed' => true,
            'rating' => 4.5,
        ], $attributes));
    }

    public function test_listing_filters_by_supplier_sepidar_code(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->makeSupplier(['name' => 'آلفا', 'supplier_sepidar_code' => 'SEP-1001']);
        $this->makeSupplier(['name' => 'بتا', 'supplier_sepidar_code' => 'SEP-2002']);

        $this->getJson('/admin/suppliers?supplier_sepidar_code=SEP-1001')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'آلفا');
    }

    public function test_listing_filters_by_name(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->makeSupplier(['name' => 'آلفا']);
        $this->makeSupplier(['name' => 'بتا']);

        $this->getJson('/admin/suppliers?name=آلفا')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'آلفا');
    }

    public function test_listing_filters_by_mobile(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $alpha = $this->makeSupplier(['name' => 'آلفا']);
        $alpha->phones()->create(['type' => 'phone', 'number' => '09120000001', 'is_default' => true]);
        $beta = $this->makeSupplier(['name' => 'بتا']);
        $beta->phones()->create(['type' => 'phone', 'number' => '09120000002', 'is_default' => true]);

        $this->getJson('/admin/suppliers?mobile=09120000001')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'آلفا');
    }

    public function test_listing_filters_by_category_and_type(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $internal = SupplierCategory::create(['name' => 'داخلی', 'slug' => 'internal', 'is_active' => true]);
        $commercial = SupplierCategory::create(['name' => 'بازرگانی', 'slug' => 'commercial', 'is_active' => true]);

        $alpha = $this->makeSupplier(['name' => 'آلفا']);
        $alpha->categories()->sync([$internal->id]);
        $beta = $this->makeSupplier(['name' => 'بتا']);
        $beta->categories()->sync([$commercial->id]);

        $this->getJson("/admin/suppliers?category_id={$internal->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'آلفا');

        $this->getJson('/admin/suppliers?type=commercial')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'بتا');
    }

    public function test_listing_filters_by_work_area(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $areaA = SupplierWorkArea::create(['name' => 'چاپ', 'slug' => 'chap']);
        $areaB = SupplierWorkArea::create(['name' => 'بسته‌بندی', 'slug' => 'packaging']);

        $alpha = $this->makeSupplier(['name' => 'آلفا']);
        $alpha->workAreas()->sync([$areaA->id]);
        $beta = $this->makeSupplier(['name' => 'بتا']);
        $beta->workAreas()->sync([$areaB->id]);

        $this->getJson("/admin/suppliers?work_area_id={$areaA->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'آلفا');
    }

    public function test_listing_filters_by_is_active(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->makeSupplier(['name' => 'آلفا', 'is_active' => true]);
        $this->makeSupplier(['name' => 'بتا', 'is_active' => false]);

        $this->getJson('/admin/suppliers?is_active=0')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'بتا');
    }

    public function test_listing_filters_by_assigned_admin(): void
    {
        $admin = $this->makeAdmin();
        $other = $this->makeAdmin('other@example.com');
        $this->actingAs($admin, 'admin-api');

        $this->makeSupplier(['name' => 'آلفا', 'assigned_admin_id' => $admin->id]);
        $this->makeSupplier(['name' => 'بتا', 'assigned_admin_id' => $other->id]);

        $this->getJson("/admin/suppliers?assigned_admin_id={$admin->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'آلفا');
    }

    public function test_listing_filters_by_rating(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->makeSupplier(['name' => 'آلفا', 'rating' => 4.8]);
        $this->makeSupplier(['name' => 'بتا', 'rating' => 4.2]);

        $this->getJson('/admin/suppliers?rating=4.8')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'آلفا');

        $this->getJson('/admin/suppliers?rating_min=4.5')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'آلفا');
    }

    public function test_create_and_update_persist_supplier_sepidar_code(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', [
            'nature' => 'legal',
            'legal_name' => 'شرکت آزمون',
            'supplier_sepidar_code' => 'SEP-9001',
            'contact_name' => 'علی رضایی',
            'contact_mobile' => '09120000000',
            'head_office_address' => 'تهران',
        ])
            ->assertCreated()
            ->assertJsonPath('data.supplier_sepidar_code', 'SEP-9001');

        $supplier = Supplier::firstOrFail();
        $officer = $this->makeSupplyOfficer();

        $this->putJson("/admin/suppliers/{$supplier->id}", [
            'supplier_sepidar_code' => 'SEP-9002',
            'assigned_admin_id' => $officer->id,
        ])->assertOk()->assertJsonPath('data.supplier_sepidar_code', 'SEP-9002');
    }

    public function test_supplier_sepidar_code_is_unique(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->makeSupplier(['name' => 'آلفا', 'supplier_sepidar_code' => 'SEP-1001']);

        $this->postJson('/admin/suppliers', [
            'nature' => 'legal',
            'legal_name' => 'شرکت آزمون',
            'supplier_sepidar_code' => 'SEP-1001',
            'contact_name' => 'علی رضایی',
            'contact_mobile' => '09120000000',
            'head_office_address' => 'تهران',
        ])->assertStatus(422)->assertJsonValidationErrors('supplier_sepidar_code');
    }
}
