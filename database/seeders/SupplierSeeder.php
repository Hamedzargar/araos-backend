<?php

namespace Database\Seeders;

use App\Enums\SupplierStatus;
use App\Models\Supplier;
use App\Models\SupplierWorkArea;
use App\Services\ApprovalService;
use App\Support\Slug;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SupplierSeeder extends Seeder
{
    public function run(): void
    {
        $suppliers = [
            [
                'nature' => 'legal',
                'name' => 'تأمین‌کننده نمونه ۱',
                'company_name' => 'شرکت چاپ نمونه',
                'registration_number' => '123456',
                'national_id' => '10101010101',
                'economic_code' => '201010101010',
                'legal_name' => 'شرکت چاپ نمونه',
                'email' => 'supplier1@example.com',
                'phone' => '09120000001',
                'landline' => '021-12345678',
                'head_office_address' => 'تهران، خیابان نمونه، پلاک ۱',
                'manager_name' => 'مدیر نمونه',
                'manager_mobile' => '09120000001',
                'financial_manager_name' => 'مدیر مالی نمونه',
                'account_holder' => 'شرکت چاپ نمونه',
                'account_number' => '1234567890',
                'sheba_number' => 'IR123456789012345678901234',
                'vat_status' => 'yes',
                'work_areas' => ['تولید مقوا', 'چاپ'],
            ],
            [
                'nature' => 'legal',
                'name' => 'تأمین‌کننده نمونه ۲',
                'company_name' => 'کارخانه بسته‌بندی',
                'registration_number' => '654321',
                'national_id' => '20202020202',
                'economic_code' => '202020202020',
                'legal_name' => 'کارخانه بسته‌بندی',
                'email' => 'supplier2@example.com',
                'phone' => '09120000002',
                'landline' => '021-87654321',
                'warehouse_address' => 'کرج، شهرک صنعتی نمونه',
                'sales_contact_name' => 'کارشناس فروش نمونه',
                'sales_contact_mobile' => '09120000002',
                'vat_status' => 'no',
                'work_areas' => ['بسته‌بندی', 'کارتن'],
            ],
            [
                'nature' => 'natural',
                'name' => 'تأمین‌کننده نمونه ۳',
                'supplier_name' => 'تولیدکننده برندینگ',
                'national_code' => '3030303030',
                'legal_name' => 'تولیدکننده برندینگ',
                'email' => 'supplier3@example.com',
                'phone' => '09120000003',
                'mobile' => '09120000003',
                'manager_name' => 'تولیدکننده نمونه',
                'vat_status' => 'yes',
                'work_areas' => ['برندینگ'],
            ],
        ];

        foreach ($suppliers as $data) {
            $workAreaNames = $data['work_areas'] ?? [];
            unset($data['work_areas']);

            // Seeded suppliers are approved so they can be assigned to inquiries.
            $data['status'] = SupplierStatus::Approved->value;

            $supplier = Supplier::updateOrCreate(['email' => $data['email']], $data);

            // Reload DB defaults (e.g. status = pending_approval) into the model.
            $supplier->refresh();

            if (! empty($workAreaNames)) {
                $areaIds = array_map(function ($name) {
                    return SupplierWorkArea::firstOrCreate(
                        ['name' => $name],
                        ['slug' => Slug::unique(Str::slug($name) ?: 'work-area', 'work_areas')],
                    )->id;
                }, $workAreaNames);

                $supplier->workAreas()->sync($areaIds);
            }

            // Ensure every seeded supplier has a pending approval request so the
            // approval workflow (approve/reject) can be exercised in dev.
            if ($supplier->status->value !== SupplierStatus::Approved->value
                && $supplier->approvalRequests()->doesntExist()) {
                (new ApprovalService)->createRequest($supplier, [
                    'request_type' => 'registration',
                ]);
            }
        }
    }
}
