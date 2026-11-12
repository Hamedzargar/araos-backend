<?php

namespace Database\Seeders;

use App\Enums\SupplierStatus;
use App\Models\Admin;
use App\Models\Department;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierDocument;
use App\Models\SupplierWorkArea;
use App\Services\ApprovalService;
use App\Support\Slug;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SupplierSeeder extends Seeder
{
    public function run(): void
    {
        $admin = Admin::where('email', 'superadmin@ara.com')->first() ?? Admin::first();
        $marketer = Admin::where('email', 'tester@ara.com')->first() ?? $admin;
        $department = Department::firstOrCreate(['slug' => 'supply'], ['name' => 'تأمین', 'is_active' => true]);

        if (! $admin) {
            return;
        }

        $variations = Product::whereNotNull('parent_id')->get()->keyBy('slug');
        $sampleFile = database_path('seeders/samples/sample.svg');

        foreach ($this->suppliers() as $index => $definition) {
            $workAreaNames = $definition['work_areas'];
            $goodsSlugs = $definition['connected_goods'];
            unset($definition['work_areas'], $definition['connected_goods']);

            $definition['status'] = SupplierStatus::PendingApproval->value;
            $definition['is_active'] = true;
            $definition['supplier_marketer_id'] = $marketer?->getKey();
            $definition['department_id'] = $department->getKey();
            $definition['created_by'] = $admin->getKey();
            $definition['rating'] = 4.2 + (($index % 8) / 10);

            $supplier = Supplier::firstOrCreate(['email' => $definition['email']], $definition);

            if (! $supplier->wasRecentlyCreated) {
                $supplier->update($definition);
                (new ApprovalService)->resetRequest($supplier);
            }

            $areaIds = array_map(function (string $name) {
                return SupplierWorkArea::firstOrCreate(
                    ['name' => $name],
                    ['slug' => Slug::unique(Str::slug($name) ?: 'work-area', 'work_areas')],
                )->getKey();
            }, $workAreaNames);

            $supplier->workAreas()->sync($areaIds);

            $goodsIds = collect($goodsSlugs)
                ->map(fn (string $slug) => $variations->get($slug)?->getKey())
                ->filter()
                ->values()
                ->all();

            $supplier->connectedGoods()->sync($goodsIds);

            if ($supplier->documents()->doesntExist() && file_exists($sampleFile)) {
                $media = $supplier->addMedia($sampleFile)->preservingOriginal()->toMediaCollection('supplier-documents');

                foreach (['official_newspaper', 'vat_cert', 'contract'] as $kind) {
                    SupplierDocument::create([
                        'supplier_id' => $supplier->getKey(),
                        'kind' => $kind,
                        'media_id' => $media->getKey(),
                        'file_name' => 'sample.svg',
                    ]);
                }
            }

            if ($supplier->approvalRequests()->doesntExist()) {
                (new ApprovalService)->createRequest($supplier, [
                    'request_type' => 'registration',
                    'created_by' => $admin->getKey(),
                ]);
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function suppliers(): array
    {
        return [
            [
                'nature' => 'legal',
                'name' => 'شرکت چاپ و بسته‌بندی آرین',
                'company_name' => 'شرکت چاپ و بسته‌بندی آرین',
                'registration_number' => '123456',
                'national_id' => '10101010101',
                'economic_code' => '201010101010',
                'legal_name' => 'شرکت چاپ و بسته‌بندی آرین',
                'email' => 'arian@supplier.test',
                'phone' => '09120001001',
                'head_office_address' => 'تهران، خیابان نمونه، پلاک ۱',
                'warehouse_address' => 'تهران، شهرک صنعتی نمونه',
                'landline' => '021-12345678',
                'mobile' => '09120001001',
                'second_landline' => '021-12345679',
                'manager_name' => 'علی رضایی',
                'manager_mobile' => '09120001001',
                'sales_contact_name' => 'سارا محمدی',
                'sales_contact_mobile' => '09120001002',
                'financial_manager_name' => 'رضا کریمی',
                'financial_manager_mobile' => '09120001003',
                'account_holder' => 'شرکت چاپ و بسته‌بندی آرین',
                'account_number' => '1234567890',
                'card_number' => '6037991234567890',
                'sheba_number' => 'IR123456789012345678901234',
                'vat_status' => 'yes',
                'work_areas' => ['چاپ', 'بسته‌بندی'],
                'connected_goods' => ['cardboard-box-khakestari', 'fluke-narenji', 'hardbox-meshki', 'envelope-sefid'],
            ],
            [
                'nature' => 'legal',
                'name' => 'کارخانه بسته‌بندی پارس',
                'company_name' => 'کارخانه بسته‌بندی پارس',
                'registration_number' => '654321',
                'national_id' => '20202020202',
                'economic_code' => '202020202020',
                'legal_name' => 'کارخانه بسته‌بندی پارس',
                'email' => 'pars@supplier.test',
                'phone' => '09120002001',
                'head_office_address' => 'کرج، بلوار صنعت، پلاک ۲',
                'warehouse_address' => 'کرج، شهرک صنعتی پارس',
                'landline' => '026-12345678',
                'mobile' => '09120002001',
                'second_landline' => '026-12345679',
                'manager_name' => 'حسین نوری',
                'manager_mobile' => '09120002001',
                'sales_contact_name' => 'مریم احمدی',
                'sales_contact_mobile' => '09120002002',
                'financial_manager_name' => 'امیر حسینی',
                'financial_manager_mobile' => '09120002003',
                'account_holder' => 'کارخانه بسته‌بندی پارس',
                'account_number' => '2234567890',
                'card_number' => '6037992234567890',
                'sheba_number' => 'IR223456789012345678901234',
                'vat_status' => 'no',
                'work_areas' => ['بسته‌بندی', 'کارتن'],
                'connected_goods' => ['cardboard-box-khakestari', 'fluke-narenji', 'hardbox-meshki', 'envelope-sefid'],
            ],
            [
                'nature' => 'natural',
                'name' => 'زهرا موسوی',
                'supplier_name' => 'زهرا موسوی',
                'national_code' => '3030303030',
                'legal_name' => 'زهرا موسوی',
                'email' => 'novin@supplier.test',
                'phone' => '09120003001',
                'head_office_address' => 'اصفهان، خیابان نوین، پلاک ۳',
                'warehouse_address' => 'اصفهان، شهرک صنعتی نوین',
                'landline' => '031-12345678',
                'mobile' => '09120003001',
                'second_landline' => '031-12345679',
                'manager_name' => 'زهرا موسوی',
                'manager_mobile' => '09120003001',
                'sales_contact_name' => 'زهرا موسوی',
                'sales_contact_mobile' => '09120003002',
                'financial_manager_name' => 'زهرا موسوی',
                'financial_manager_mobile' => '09120003003',
                'account_holder' => 'زهرا موسوی',
                'account_number' => '3234567890',
                'card_number' => '6037993234567890',
                'sheba_number' => 'IR323456789012345678901234',
                'vat_status' => 'yes',
                'work_areas' => ['برندینگ'],
                'connected_goods' => ['plaque-zard', 'keychain-khakestari', 'medal-zard', 'banderole-ghermez', 'label-abi', 'business-card-sefid', 'postcard-zard'],
            ],
            [
                'nature' => 'legal',
                'name' => 'صنایع دستی آرا',
                'company_name' => 'صنایع دستی آرا',
                'registration_number' => '112233',
                'national_id' => '40404040404',
                'economic_code' => '404040404040',
                'legal_name' => 'صنایع دستی آرا',
                'email' => 'ara@supplier.test',
                'phone' => '09120004001',
                'head_office_address' => 'شیراز، خیابان دستی، پلاک ۴',
                'warehouse_address' => 'شیراز، شهرک صنایع دستی',
                'landline' => '071-12345678',
                'mobile' => '09120004001',
                'second_landline' => '071-12345679',
                'manager_name' => 'محمد کریمی',
                'manager_mobile' => '09120004001',
                'sales_contact_name' => 'نگار رضایی',
                'sales_contact_mobile' => '09120004002',
                'financial_manager_name' => 'بهرام احمدی',
                'financial_manager_mobile' => '09120004003',
                'account_holder' => 'صنایع دستی آرا',
                'account_number' => '4234567890',
                'card_number' => '6037994234567890',
                'sheba_number' => 'IR423456789012345678901234',
                'vat_status' => 'yes',
                'work_areas' => ['صنایع دستی'],
                'connected_goods' => ['photo-frame-sefid', 'ceramic-pot-sefid', 'decorative-statue-khakestari', 'fabric-bracelet-abi'],
            ],
            [
                'nature' => 'legal',
                'name' => 'چاپخانه دیجیتال مهر',
                'company_name' => 'چاپخانه دیجیتال مهر',
                'registration_number' => '445566',
                'national_id' => '50505050505',
                'economic_code' => '505050505050',
                'legal_name' => 'چاپخانه دیجیتال مهر',
                'email' => 'mehr@supplier.test',
                'phone' => '09120005001',
                'head_office_address' => 'تهران، خیابان مهر، پلاک ۵',
                'warehouse_address' => 'تهران، شهرک چاپ',
                'landline' => '021-22345678',
                'mobile' => '09120005001',
                'second_landline' => '021-22345679',
                'manager_name' => 'کاوه شریفی',
                'manager_mobile' => '09120005001',
                'sales_contact_name' => 'الهام صادقی',
                'sales_contact_mobile' => '09120005002',
                'financial_manager_name' => 'فرهاد مرادی',
                'financial_manager_mobile' => '09120005003',
                'account_holder' => 'چاپخانه دیجیتال مهر',
                'account_number' => '5234567890',
                'card_number' => '6037995234567890',
                'sheba_number' => 'IR523456789012345678901234',
                'vat_status' => 'yes',
                'work_areas' => ['چاپ'],
                'connected_goods' => ['banderole-ghermez', 'label-abi', 'business-card-sefid', 'postcard-zard'],
            ],
            [
                'nature' => 'natural',
                'name' => 'مهدی کاظمی',
                'supplier_name' => 'مهدی کاظمی',
                'national_code' => '6060606060',
                'legal_name' => 'مهدی کاظمی',
                'email' => 'nuts@supplier.test',
                'phone' => '09120006001',
                'head_office_address' => 'تبریز، خیابان آجیل، پلاک ۶',
                'warehouse_address' => 'تبریز، شهرک مواد غذایی',
                'landline' => '041-12345678',
                'mobile' => '09120006001',
                'second_landline' => '041-12345679',
                'manager_name' => 'مهدی کاظمی',
                'manager_mobile' => '09120006001',
                'sales_contact_name' => 'مهدی کاظمی',
                'sales_contact_mobile' => '09120006002',
                'financial_manager_name' => 'مهدی کاظمی',
                'financial_manager_mobile' => '09120006003',
                'account_holder' => 'مهدی کاظمی',
                'account_number' => '6234567890',
                'card_number' => '6037996234567890',
                'sheba_number' => 'IR623456789012345678901234',
                'vat_status' => 'no',
                'work_areas' => ['آجیل و مغز'],
                'connected_goods' => ['paper-cup-sefid', 'paper-plate-sefid', 'paper-napkin-sefid'],
            ],
            [
                'nature' => 'legal',
                'name' => 'بسته‌بندی سبز',
                'company_name' => 'بسته‌بندی سبز',
                'registration_number' => '778899',
                'national_id' => '70707070707',
                'economic_code' => '707070707070',
                'legal_name' => 'بسته‌بندی سبز',
                'email' => 'green@supplier.test',
                'phone' => '09120007001',
                'head_office_address' => 'مشهد، خیابان سبز، پلاک ۷',
                'warehouse_address' => 'مشهد، شهرک صنعتی سبز',
                'landline' => '051-12345678',
                'mobile' => '09120007001',
                'second_landline' => '051-12345679',
                'manager_name' => 'بابک نیکخواه',
                'manager_mobile' => '09120007001',
                'sales_contact_name' => 'شیما رستمی',
                'sales_contact_mobile' => '09120007002',
                'financial_manager_name' => 'آرش قاسمی',
                'financial_manager_mobile' => '09120007003',
                'account_holder' => 'بسته‌بندی سبز',
                'account_number' => '7234567890',
                'card_number' => '6037997234567890',
                'sheba_number' => 'IR723456789012345678901234',
                'vat_status' => 'yes',
                'work_areas' => ['بسته‌بندی'],
                'connected_goods' => ['cardboard-box-khakestari'],
            ],
        ];
    }
}
