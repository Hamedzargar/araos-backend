<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\CustomerUnitNegotiator;
use App\Models\InputSource;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeadImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = [
        'نام تجاری',
        'واحد سازمانی',
        'نام و نام خانوادگی رابط',
        'شماره تماس رابط',
        'نوع لید',
        'نوع تعامل',
        'کانال ورودی',
        'یادداشت',
        'معرف',
        'شماره تماس معرف',
        'نام کانال دیگر',
    ];

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Actor',
            'last_name' => 'Admin',
            'email' => 'lead-importer@example.com',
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

        $path = tempnam(sys_get_temp_dir(), 'lead_import_test_');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return new UploadedFile(
            $path,
            'leads.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    /**
     * @param  array<int, mixed>  $overrides  index => value
     */
    private function row(array $overrides = []): array
    {
        $row = [
            'شرکت آزمون الف',
            'مارکتینگ',
            'علی رضایی',
            '09120000001',
            'دریافت',
            'تلفنی',
            'اینستاگرام',
            'یادداشت تست',
            null,
            null,
            null,
        ];

        foreach ($overrides as $index => $value) {
            $row[$index] = $value;
        }

        return $row;
    }

    public function test_bulk_import_creates_leads_through_evaluation(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        InputSource::create(['name' => 'اینستاگرام', 'is_active' => true]);

        $invalid = $this->row([0 => null, 2 => 'رضا کریمی', 3 => '09120000003']);

        $this->post('/admin/leads/import', ['file' => $this->makeXlsx([
            $this->row(),
            $this->row([0 => 'استارتاپ آزمون', 1 => 'فروش', 2 => 'سارا محمدی', 3 => '09120000002', 4 => 'ارسال', 5 => 'حضوری']),
            $this->row(),
            $invalid,
        ])])
            ->assertOk()
            ->assertJsonPath('data.total_rows', 4)
            ->assertJsonPath('data.created', 2)
            ->assertJsonPath('data.skipped', 1)
            ->assertJsonPath('data.failed', 1);

        $this->assertDatabaseCount('leads', 2);

        $lead = Lead::whereHas('customer', fn ($q) => $q->where('trade_name', 'شرکت آزمون الف'))->firstOrFail();
        $this->assertSame('lead', $lead->stage->value);
        $this->assertFalse($lead->is_second_lead);
        $this->assertDatabaseHas('notes', ['notable_id' => $lead->id, 'body' => 'یادداشت تست']);
    }

    public function test_bulk_import_creates_second_lead_when_unit_has_negotiator(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        InputSource::create(['name' => 'اینستاگرام', 'is_active' => true]);

        $customer = Customer::create(['legal_name' => 'شرکت موجود', 'trade_name' => 'شرکت موجود']);
        $user = User::create([
            'first_name' => 'Test',
            'last_name' => 'User',
            'phone_number' => '09120000099',
            'email' => 'existing@example.com',
            'password' => bcrypt('password'),
        ]);
        $customer->customerUsers()->create([
            'user_id' => $user->id,
            'organizational_unit' => 'marketing',
            'is_default' => true,
        ]);
        CustomerUnitNegotiator::create([
            'customer_id' => $customer->id,
            'organization_unit' => 'marketing',
            'admin_id' => $admin->id,
            'assigned_at' => now(),
        ]);

        $this->post('/admin/leads/import', ['file' => $this->makeXlsx([
            $this->row([0 => 'شرکت موجود', 2 => 'علی رضایی', 3 => '09120000009']),
        ])])
            ->assertOk()
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.rows.0.is_second_lead', true);

        $lead = Lead::firstOrFail();
        $this->assertTrue($lead->is_second_lead);
        $this->assertSame('lead', $lead->stage->value);
    }

    public function test_referrer_channel_requires_referrer_fields(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        InputSource::create([
            'name' => 'معرفی مشتریان',
            'is_active' => true,
            'requires_referrer' => true,
        ]);

        $this->post('/admin/leads/import', ['file' => $this->makeXlsx([
            $this->row([0 => 'شرکت بدون معرف', 3 => '09120000011', 6 => 'معرفی مشتریان']),
        ])])
            ->assertOk()
            ->assertJsonPath('data.failed', 1)
            ->assertJsonStructure(['data' => ['rows' => [['errors' => ['referrer_name']]]]]);

        $this->post('/admin/leads/import', ['file' => $this->makeXlsx([
            $this->row([0 => 'شرکت با معرف', 3 => '09120000012', 6 => 'معرفی مشتریان', 8 => 'مریم احمدی', 9 => '09120000013']),
        ])])
            ->assertOk()
            ->assertJsonPath('data.created', 1);
    }

    public function test_import_template_downloads_with_sample_rows(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $response = $this->get('/admin/leads/import/template')
            ->assertOk()
            ->assertDownload('lead-import-template.xlsx');

        $path = $response->baseResponse->getFile()->getPathname();
        $sheet = IOFactory::load($path)->getSheet(0);

        $this->assertSame('شرکت نمونه الف', $sheet->getCell('A2')->getValue());
        $this->assertSame('استارتاپ نمونه', $sheet->getCell('A3')->getValue());
        $this->assertSame('شرکت معرفی‌شده', $sheet->getCell('A4')->getValue());
    }
}
