<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierCategory;
use App\Models\SupplierWorkArea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SupplierWizardTest extends TestCase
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

    protected function makeProduct(string $name): Product
    {
        $parent = Product::create([
            'name' => $name.' Parent',
            'slug' => Str::slug($name).'-parent-'.Str::random(4),
        ]);

        return Product::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::random(4),
            'parent_id' => $parent->id,
        ]);
    }

    protected function makeMedia(): int
    {
        return DB::table('media')->insertGetId([
            'collection_name' => 'uploads',
            'name' => 'document.pdf',
            'file_name' => 'document.pdf',
            'mime_type' => 'application/pdf',
            'disk' => 'local',
            'size' => 1024,
            'manipulations' => json_encode([]),
            'custom_properties' => json_encode([]),
            'generated_conversions' => json_encode([]),
            'responsive_images' => json_encode([]),
        ]);
    }

    protected function makeWorkArea(string $name): SupplierWorkArea
    {
        return SupplierWorkArea::create([
            'name' => $name,
            'slug' => Str::slug($name) ?: 'work-area',
        ]);
    }

    protected function makeSupplyOfficer(): Admin
    {
        $permission = Permission::firstOrCreate([
            'name' => 'supply.officer',
            'guard_name' => 'admin-api',
        ]);

        $admin = Admin::firstOrCreate(
            ['email' => 'officer@example.com'],
            [
                'first_name' => 'Supply',
                'last_name' => 'Officer',
                'password' => bcrypt('password'),
            ],
        );

        $admin->givePermissionTo($permission);

        return $admin;
    }

    protected function wizardPayload(array $overrides = []): array
    {
        return array_merge([
            'nature' => 'legal',
            'legal_name' => 'شرکت نمونه',
            'supplier_sepidar_code' => 'SEP-0001',
            'contact_name' => 'علی رضایی',
            'head_office_address' => 'تهران، خیابان نمونه، پلاک ۱',
            'contact_mobile' => '09120000000',
            'registration_number' => '12345',
            'national_id' => '111111111111',
            'economic_code' => '222222222',
            'landline' => '021-12345678',
            'warehouse_address' => 'تهران، شهرک صنعتی نمونه',
            'financial_manager_name' => 'رضا کریمی',
            'financial_manager_mobile' => '09120000001',
            'assigned_admin_id' => $this->makeSupplyOfficer()->id,
            'bank_accounts' => [[
                'bank_name' => 'بانک ملت',
                'account_holder' => 'شرکت نمونه',
                'account_number' => '1234567890',
                'card_number' => '6037991234567890',
                'sheba_number' => 'IR123456789012345678901234',
            ]],
            'connected_goods' => [],
            'documents' => [],
        ], $overrides);
    }

    public function test_create_supplier_with_full_wizard_payload(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct('جعبه مقوایی');
        $mediaId = $this->makeMedia();
        $area = $this->makeWorkArea('تولید مقوا');
        $category = SupplierCategory::create(['name' => 'بسته‌بندی', 'slug' => 'bastebandi']);

        $supplierId = $this->postJson('/admin/suppliers', $this->wizardPayload([
            'work_area_ids' => [$area->id],
            'category_ids' => [$category->id],
            'connected_goods' => [['id' => $product->id]],
            'documents' => [['kind' => 'contract', 'media_id' => $mediaId, 'file_name' => 'contract.pdf']],
        ]))->assertCreated()->json('data.id');

        $this->assertDatabaseHas('suppliers', ['nature' => 'legal', 'legal_name' => 'شرکت نمونه']);
        $this->assertDatabaseHas('work_areas', ['name' => 'تولید مقوا', 'slug' => 'tolyd-mkoa']);
        $this->assertDatabaseHas('supplier_work_area', ['supplier_id' => $supplierId, 'work_area_id' => $area->id]);
        $this->assertDatabaseHas('product_supplier', ['supplier_id' => $supplierId, 'product_id' => $product->id]);
        $this->assertDatabaseHas('supplier_documents', ['kind' => 'contract', 'media_id' => $mediaId]);
        $this->assertDatabaseHas('supplier_phones', ['supplier_id' => $supplierId, 'number' => '09120000000', 'is_default' => true]);
        $this->assertDatabaseHas('supplier_bank_accounts', ['supplier_id' => $supplierId, 'bank_name' => 'بانک ملت']);
        $this->assertDatabaseHas('suppliers', ['id' => $supplierId, 'is_profile_completed' => true]);
    }

    public function test_nature_conditional_validation(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        // Natural supplier must provide supplier_name + national_code
        $this->postJson('/admin/suppliers', $this->wizardPayload([
            'nature' => 'natural',
            'legal_name' => null,
            'registration_number' => null,
            'national_id' => null,
            'economic_code' => null,
        ]))->assertStatus(422);
    }

    public function test_non_nature_fields_accept_null_on_create(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        // Legal supplier: natural-only fields sent as null must be accepted
        $this->postJson('/admin/suppliers', $this->wizardPayload([
            'supplier_name' => null,
            'national_code' => null,
        ]))->assertCreated();

        // Natural supplier: legal-only fields sent as null must be accepted
        $this->postJson('/admin/suppliers', $this->wizardPayload([
            'nature' => 'natural',
            'legal_name' => null,
            'registration_number' => null,
            'national_id' => null,
            'economic_code' => null,
            'supplier_name' => 'تأمین‌کننده حقیقی',
            'national_code' => '1234567890',
            'supplier_sepidar_code' => 'SEP-0002',
        ]))->assertCreated();
    }

    public function test_non_nature_fields_accept_null_on_update(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();
        $supplier = Supplier::firstOrFail();

        $this->putJson("/admin/suppliers/{$supplier->id}", $this->wizardPayload([
            'supplier_name' => null,
            'national_code' => null,
        ]))->assertOk();
    }

    public function test_update_supplier_syncs_nested_resources(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $productA = $this->makeProduct('کالای الف');
        $productB = $this->makeProduct('کالای ب');
        $mediaId = $this->makeMedia();
        $oldArea = $this->makeWorkArea('تولید مقوا');
        $newArea = $this->makeWorkArea('بسته‌بندی');

        $this->postJson('/admin/suppliers', $this->wizardPayload([
            'work_area_ids' => [$oldArea->id],
            'connected_goods' => [['id' => $productA->id]],
            'documents' => [['kind' => 'contract', 'media_id' => $mediaId]],
        ]))->assertCreated();

        $supplier = Supplier::firstOrFail();

        // Update: replace work area, switch connected good, drop documents
        $this->putJson("/admin/suppliers/{$supplier->id}", $this->wizardPayload([
            'legal_name' => 'تأمین‌کننده به‌روزرسانی',
            'work_area_ids' => [$newArea->id],
            'connected_goods' => [['id' => $productB->id]],
            'documents' => [],
        ]))->assertOk();

        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'legal_name' => 'تأمین‌کننده به‌روزرسانی']);

        // The old area row persists in the shared taxonomy; only the pivot link is replaced.
        $this->assertDatabaseMissing('supplier_work_area', ['supplier_id' => $supplier->id, 'work_area_id' => $oldArea->id]);
        $this->assertDatabaseHas('supplier_work_area', ['supplier_id' => $supplier->id, 'work_area_id' => $newArea->id]);

        $this->assertDatabaseHas('product_supplier', ['supplier_id' => $supplier->id, 'product_id' => $productB->id]);
        $this->assertDatabaseMissing('product_supplier', ['supplier_id' => $supplier->id, 'product_id' => $productA->id]);
        $this->assertDatabaseMissing('supplier_documents', ['supplier_id' => $supplier->id]);
    }

    public function test_attach_and_detach_goods_with_reason(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $productA = $this->makeProduct('کالای الف');
        $productB = $this->makeProduct('کالای ب');

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();
        $supplier = Supplier::firstOrFail();

        // Attach two goods
        $this->postJson("/admin/suppliers/{$supplier->id}/goods", [
            'goods_ids' => [$productA->id, $productB->id],
        ])->assertOk();

        $this->assertDatabaseHas('product_supplier', ['supplier_id' => $supplier->id, 'product_id' => $productA->id]);
        $this->assertDatabaseHas('product_supplier', ['supplier_id' => $supplier->id, 'product_id' => $productB->id]);

        // Detach one with a reason -> pivot row gone + audit row with reason
        $this->deleteJson("/admin/suppliers/{$supplier->id}/goods/{$productA->id}", [
            'reason' => 'توقف همکاری',
            'notes' => 'قیمت نامناسب',
        ])->assertOk();

        $this->assertDatabaseMissing('product_supplier', ['supplier_id' => $supplier->id, 'product_id' => $productA->id]);
        $this->assertDatabaseHas('product_supplier', ['supplier_id' => $supplier->id, 'product_id' => $productB->id]);

        $log = AuditLog::where('action', 'supplier.goods.detached')->firstOrFail();
        $this->assertSame($supplier->id, $log->subject_id);
        $this->assertSame('توقف همکاری', $log->metadata['reason']);
        $this->assertSame($productA->id, $log->metadata['product_id']);
    }

    public function test_work_area_crud_generates_unique_slug(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers/work-areas', ['name' => 'تولید مقوا'])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'tolyd-mkoa');

        $area = SupplierWorkArea::firstOrFail();

        // Same name again -> unique suffixed slug.
        $this->postJson('/admin/suppliers/work-areas', ['name' => 'تولید مقوا'])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'tolyd-mkoa-2');

        $this->getJson('/admin/suppliers/work-areas')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['slug' => 'tolyd-mkoa'])
            ->assertJsonFragment(['slug' => 'tolyd-mkoa-2']);

        $this->putJson("/admin/suppliers/work-areas/{$area->id}", ['name' => 'چاپ'])
            ->assertOk()
            ->assertJsonPath('data.name', 'چاپ')
            ->assertJsonPath('data.slug', 'chap');

        $this->deleteJson("/admin/suppliers/work-areas/{$area->id}")->assertNoContent();
        $this->assertDatabaseMissing('work_areas', ['id' => $area->id]);
    }

    public function test_detail_returns_full_object(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct('جعبه مقوایی');
        $mediaId = $this->makeMedia();
        $area = $this->makeWorkArea('تولید مقوا');

        $this->postJson('/admin/suppliers', $this->wizardPayload([
            'work_area_ids' => [$area->id],
            'connected_goods' => [['id' => $product->id]],
            'documents' => [['kind' => 'vat_cert', 'media_id' => $mediaId]],
        ]))->assertCreated();

        $supplier = Supplier::firstOrFail();

        $this->getJson("/admin/suppliers/{$supplier->id}")
            ->assertOk()
            ->assertJsonPath('data.nature', 'legal')
            ->assertJsonCount(1, 'data.work_areas')
            ->assertJsonPath('data.work_areas.0.slug', 'tolyd-mkoa')
            ->assertJsonCount(1, 'data.connected_goods')
            ->assertJsonCount(1, 'data.documents')
            ->assertJsonPath('data.connected_goods.0.id', $product->id);
    }

    public function test_attach_goods_rejects_non_variation(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $root = Product::create(['name' => 'Root', 'slug' => 'root-'.Str::random(4)]);

        $this->postJson('/admin/suppliers', $this->wizardPayload())->assertCreated();
        $supplier = Supplier::firstOrFail();

        $this->postJson("/admin/suppliers/{$supplier->id}/goods", [
            'goods_ids' => [$root->id],
        ])->assertStatus(422)->assertJsonValidationErrors('goods_ids.0');
    }

    public function test_wizard_rejects_non_variation_connected_goods(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $root = Product::create(['name' => 'Root', 'slug' => 'root-'.Str::random(4)]);

        $this->postJson('/admin/suppliers', $this->wizardPayload([
            'connected_goods' => [['id' => $root->id]],
        ]))->assertStatus(422)->assertJsonValidationErrors('connected_goods.0.id');
    }

    public function test_supplier_goods_endpoint_exposes_inquiries_enabled(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct('کالای الف');

        $this->postJson('/admin/suppliers', $this->wizardPayload([
            'connected_goods' => [['id' => $product->id]],
        ]))->assertCreated();

        $supplier = Supplier::firstOrFail();

        $this->getJson("/admin/suppliers/{$supplier->id}/goods")
            ->assertOk()
            ->assertJsonPath('data.0.id', $product->id)
            ->assertJsonPath('data.0.suppliers.0.id', $supplier->id)
            ->assertJsonPath('data.0.suppliers.0.inquiries_enabled', true);

        $this->postJson("/admin/products/{$product->id}/supplier-inquiry-preference", [
            'supplier_id' => $supplier->id,
            'inquiries_enabled' => false,
        ])->assertOk();

        $this->getJson("/admin/suppliers/{$supplier->id}/goods")
            ->assertOk()
            ->assertJsonPath('data.0.suppliers.0.inquiries_enabled', false);
    }
}
