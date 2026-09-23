<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierWorkArea;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SupplierWizardTest extends TestCase
{
    use DatabaseMigrations;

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
        return Product::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::random(4),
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

    protected function wizardPayload(array $overrides = []): array
    {
        return array_merge([
            'nature' => 'legal',
            'company_name' => 'شرکت نمونه',
            'registration_number' => '12345',
            'national_id' => '111111111111',
            'economic_code' => '222222222',
            'name' => 'تأمین‌کننده نمونه',
            'vat_status' => 'yes',
            'work_areas' => [
                ['name' => 'تولید مقوا', 'main_areas' => ['تولید'], 'sub_areas' => ['جعبه']],
            ],
            'connected_goods' => [],
            'documents' => [],
        ], $overrides);
    }

    public function test_create_supplier_with_full_wizard_payload(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct('جعبه مقوایی');
        $mediaId = $this->makeMedia();

        $this->postJson('/admin/suppliers', $this->wizardPayload([
            'connected_goods' => [['id' => $product->id]],
            'documents' => [['kind' => 'contract', 'media_id' => $mediaId, 'file_name' => 'contract.pdf']],
        ]))->assertCreated();

        $this->assertDatabaseHas('suppliers', ['nature' => 'legal', 'company_name' => 'شرکت نمونه']);
        $this->assertDatabaseHas('work_areas', ['name' => 'تولید مقوا']);
        $this->assertDatabaseHas('supplier_work_area', ['supplier_id' => 1]);
        $this->assertDatabaseHas('product_supplier', ['supplier_id' => 1, 'product_id' => $product->id]);
        $this->assertDatabaseHas('supplier_documents', ['kind' => 'contract', 'media_id' => $mediaId]);
    }

    public function test_nature_conditional_validation(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        // Natural supplier must provide supplier_name + national_code
        $this->postJson('/admin/suppliers', $this->wizardPayload([
            'nature' => 'natural',
            'company_name' => null,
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
            'sales_contact_mobile' => null,
        ]))->assertCreated();

        // Natural supplier: legal-only fields sent as null must be accepted
        $this->postJson('/admin/suppliers', $this->wizardPayload([
            'nature' => 'natural',
            'company_name' => null,
            'registration_number' => null,
            'national_id' => null,
            'economic_code' => null,
            'manager_name' => null,
            'manager_mobile' => null,
            'second_landline' => null,
            'supplier_name' => 'تأمین‌کننده حقیقی',
            'national_code' => '1234567890',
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
            'sales_contact_mobile' => null,
        ]))->assertOk();
    }

    public function test_update_supplier_syncs_nested_resources(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $productA = $this->makeProduct('کالای الف');
        $productB = $this->makeProduct('کالای ب');
        $mediaId = $this->makeMedia();

        $this->postJson('/admin/suppliers', $this->wizardPayload([
            'connected_goods' => [['id' => $productA->id]],
            'documents' => [['kind' => 'contract', 'media_id' => $mediaId]],
        ]))->assertCreated();

        $supplier = Supplier::firstOrFail();

        // Update: replace work area, switch connected good, drop documents
        $this->putJson("/admin/suppliers/{$supplier->id}", $this->wizardPayload([
            'name' => 'تأمین‌کننده به‌روزرسانی',
            'work_areas' => [
                ['name' => 'بسته‌بندی', 'main_areas' => ['بسته‌بندی'], 'sub_areas' => ['کارتن']],
            ],
            'connected_goods' => [['id' => $productB->id]],
            'documents' => [],
        ]))->assertOk();

        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'name' => 'تأمین‌کننده به‌روزرسانی']);
        $this->assertDatabaseHas('work_areas', ['name' => 'بسته‌بندی']);

        // The old area row persists in the shared taxonomy; only the pivot link is replaced.
        $oldArea = SupplierWorkArea::where('name', 'تولید مقوا')->firstOrFail();
        $newArea = SupplierWorkArea::where('name', 'بسته‌بندی')->firstOrFail();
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

    public function test_work_areas_taxonomy(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/suppliers/work-areas', [
            'name' => 'تولید مقوا',
            'main_areas' => ['تولید'],
            'sub_areas' => ['جعبه'],
        ])->assertCreated();

        $this->getJson('/admin/suppliers/work-areas')
            ->assertOk()
            ->assertJsonCount(1, 'work_areas')
            ->assertJsonPath('work_areas.0.name', 'تولید مقوا');
    }

    public function test_detail_returns_full_object(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct('جعبه مقوایی');
        $mediaId = $this->makeMedia();

        $this->postJson('/admin/suppliers', $this->wizardPayload([
            'connected_goods' => [['id' => $product->id]],
            'documents' => [['kind' => 'vat_cert', 'media_id' => $mediaId]],
        ]))->assertCreated();

        $supplier = Supplier::firstOrFail();

        $this->getJson("/admin/suppliers/{$supplier->id}")
            ->assertOk()
            ->assertJsonPath('data.nature', 'legal')
            ->assertJsonCount(1, 'data.work_areas')
            ->assertJsonCount(1, 'data.connected_goods')
            ->assertJsonCount(1, 'data.documents')
            ->assertJsonPath('data.connected_goods.0.id', $product->id);
    }
}
