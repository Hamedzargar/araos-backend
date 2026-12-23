<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Supplier;
use App\Models\SupplierCategory;
use App\Models\SupplierWorkArea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SupplierImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = [
        'نوع تامین‌کننده',
        'نام حقوقی',
        'نام حقیقی',
        'نام رابط',
        'موبایل رابط',
        'آدرس دفتر مرکزی',
        'دسته‌بندی‌ها',
        'حوزه‌های کاری',
        'شناسه ملی',
        'کد ملی',
        'کد اقتصادی',
        'تلفن ثابت',
        'آدرس انبار',
        'نام مدیر مالی',
        'موبایل مدیر مالی',
        'نام بانک',
        'صاحب حساب',
        'شماره حساب',
        'شماره کارت',
        'شماره شبا',
        'کد سپیدار',
    ];

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Actor',
            'last_name' => 'Admin',
            'email' => 'importer@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    private function makeXlsx(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(self::HEADERS, null, 'A1');
        $sheet->fromArray($rows, null, 'A2');

        $path = tempnam(sys_get_temp_dir(), 'supplier_import_test_');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return new UploadedFile(
            $path,
            'suppliers.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    private function legalRow(): array
    {
        return [
            'حقوقی', 'شرکت آزمون الف', null, 'علی رضایی', '09120000001',
            'تهران، خیابان نمونه', 'بازرگانی', 'چاپ و شخصی‌سازی',
            '11111111111', null, '222222222', '021-12345678',
            'تهران، انبار', 'رضا کریمی', '09120000002',
            'بانک ملت', 'شرکت آزمون الف', '1234567890', '6037991234567890',
            'IR123456789012345678901234', 'SEP-1001',
        ];
    }

    private function naturalRow(): array
    {
        return [
            'حقیقی', null, 'زهرا آزمون', 'زهرا آزمون', '09120000003',
            'تهران، خیابان دوم', 'بازرگانی', 'چاپ و شخصی‌سازی',
            null, '0012345678', '222222223', '021-12345679',
            'تهران، انبار ۲', 'زهرا آزمون', '09120000003',
            'بانک صادرات', 'زهرا آزمون', '9876543210', '6037991234567891',
            'IR987654321098765432109876', 'SEP-1002',
        ];
    }

    public function test_bulk_import_creates_pending_suppliers(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        SupplierCategory::create(['name' => 'بازرگانی', 'slug' => 'bazargami']);
        SupplierWorkArea::create(['name' => 'چاپ و شخصی‌سازی', 'slug' => 'chap']);

        $invalid = $this->legalRow();
        $invalid[1] = 'شرکت ناقص';
        $invalid[3] = null;

        $file = $this->makeXlsx([
            $this->legalRow(),
            $this->naturalRow(),
            $this->legalRow(),
            $invalid,
        ]);

        $this->post('/admin/suppliers/import', ['file' => $file])
            ->assertOk()
            ->assertJsonPath('data.total_rows', 4)
            ->assertJsonPath('data.created', 2)
            ->assertJsonPath('data.skipped', 1)
            ->assertJsonPath('data.failed', 1);

        $this->assertDatabaseCount('suppliers', 2);

        $legal = Supplier::where('legal_name', 'شرکت آزمون الف')->firstOrFail();
        $this->assertSame('pending_approval', $legal->status->value);
        $this->assertFalse($legal->is_approved);
        $this->assertNull($legal->assigned_admin_id);
        $this->assertTrue($legal->is_profile_completed);
        $this->assertDatabaseHas('supplier_phones', ['supplier_id' => $legal->id, 'number' => '09120000001']);
        $this->assertDatabaseHas('supplier_bank_accounts', ['supplier_id' => $legal->id, 'bank_name' => 'بانک ملت']);
        $this->assertDatabaseHas('supplier_supplier_category', ['supplier_id' => $legal->id]);
        $this->assertDatabaseHas('supplier_work_area', ['supplier_id' => $legal->id]);

        $natural = Supplier::where('supplier_name', 'زهرا آزمون')->firstOrFail();
        $this->assertSame('pending_approval', $natural->status->value);
        $this->assertFalse($natural->is_approved);
        $this->assertNull($natural->assigned_admin_id);
        $this->assertTrue($natural->is_profile_completed);
    }

    public function test_import_with_only_creation_fields_is_not_profile_completed(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        SupplierCategory::create(['name' => 'بازرگانی', 'slug' => 'bazargami']);
        SupplierWorkArea::create(['name' => 'چاپ و شخصی‌سازی', 'slug' => 'chap']);

        $row = [
            'حقوقی', 'شرکت ناقص', null, 'علی رضایی', '09120000001',
            'تهران، خیابان نمونه', 'بازرگانی', 'چاپ و شخصی‌سازی',
            null, null, null, null, null, null, null, null, null, null, null, null, null,
        ];

        $this->post('/admin/suppliers/import', ['file' => $this->makeXlsx([$row])])
            ->assertOk()
            ->assertJsonPath('data.created', 1);

        $supplier = Supplier::where('legal_name', 'شرکت ناقص')->firstOrFail();
        $this->assertFalse($supplier->is_profile_completed);
    }

    public function test_import_template_downloads_with_sample_rows(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $response = $this->get('/admin/suppliers/import/template')
            ->assertOk()
            ->assertDownload('supplier-import-template.xlsx');

        $path = $response->baseResponse->getFile()->getPathname();
        $sheet = IOFactory::load($path)->getSheet(0);

        $this->assertSame('حقوقی', $sheet->getCell('A2')->getValue());
        $this->assertSame('حقیقی', $sheet->getCell('A3')->getValue());
        $this->assertSame('شرکت چاپ و بسته‌بندی آرین', $sheet->getCell('B2')->getValue());
        $this->assertSame('زهرا موسوی', $sheet->getCell('C3')->getValue());
    }

    public function test_legal_supplier_with_national_code_is_rejected_as_human_mistake(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        SupplierCategory::create(['name' => 'بازرگانی', 'slug' => 'bazargami']);
        SupplierWorkArea::create(['name' => 'چاپ و شخصی‌سازی', 'slug' => 'chap']);

        $row = $this->legalRow();
        $row[8] = null;
        $row[9] = '0012345678';

        $this->post('/admin/suppliers/import', ['file' => $this->makeXlsx([$row])])
            ->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.failed', 1)
            ->assertJsonPath('data.rows.0.status', 'failed')
            ->assertJsonStructure(['data' => ['rows' => [['errors' => ['national_code']]]]]);

        $this->assertDatabaseCount('suppliers', 0);
    }
}
