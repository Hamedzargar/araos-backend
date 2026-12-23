<?php

namespace Database\Seeders;

use App\Enums\SupplierStatus;
use App\Models\Admin;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierBankAccount;
use App\Models\SupplierCategory;
use App\Models\SupplierDocument;
use App\Models\SupplierPhone;
use App\Models\SupplierWorkArea;
use App\Support\Slug;
use App\Support\SupplierProfileCompleteness;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SupplierSeeder extends Seeder
{
    public function run(): void
    {
        $admin = Admin::where('email', 'superadmin@ara.com')->first() ?? Admin::first();
        $assignedAdmin = Admin::where('email', 'tester@ara.com')->first() ?? $admin;

        if (! $admin) {
            return;
        }

        $variations = Product::whereNotNull('parent_id')->get()->keyBy('slug');
        $sampleFile = database_path('seeders/samples/sample.svg');

        foreach ($this->suppliers() as $index => $definition) {
            $workAreaNames = $definition['work_areas'];
            $categoryNames = $definition['categories'];
            $goodsSlugs = $definition['connected_goods'];
            $phones = $definition['phones'];
            $bankAccounts = $definition['bank_accounts'];

            unset(
                $definition['work_areas'],
                $definition['categories'],
                $definition['connected_goods'],
                $definition['phones'],
                $definition['bank_accounts'],
            );

            $definition['name'] = $definition['legal_name'] ?? $definition['supplier_name'];
            $definition['status'] = SupplierStatus::PendingApproval->value;
            $definition['is_approved'] = false;
            $definition['rejection_reason_id'] = null;
            $definition['rejection_reason_title'] = null;
            $definition['rejection_notes'] = null;
            $definition['is_active'] = true;
            $definition['assigned_admin_id'] = $assignedAdmin?->getKey();
            $definition['created_by'] = $admin->getKey();
            $definition['rating'] = 4.2 + (($index % 8) / 10);

            $supplier = Supplier::firstOrCreate(['email' => $definition['email']], $definition);

            if (! $supplier->wasRecentlyCreated) {
                $supplier->update($definition);
            }

            $areaIds = array_map(function (string $name) {
                return SupplierWorkArea::firstOrCreate(
                    ['name' => $name],
                    ['slug' => Slug::unique(Str::slug($name) ?: 'work-area', 'work_areas')],
                )->getKey();
            }, $workAreaNames);

            $supplier->workAreas()->sync($areaIds);

            $categoryIds = array_map(function (string $name) {
                return SupplierCategory::firstOrCreate(
                    ['name' => $name],
                    ['slug' => Slug::unique(Str::slug($name) ?: 'supplier-category', 'supplier_categories'), 'is_active' => true],
                )->getKey();
            }, $categoryNames);

            $supplier->categories()->sync($categoryIds);

            $supplier->phones()->delete();
            foreach ($phones as $phoneIndex => $phone) {
                SupplierPhone::create([
                    'supplier_id' => $supplier->getKey(),
                    'type' => $phone['type'],
                    'number' => $phone['number'],
                    'extension' => $phone['extension'] ?? null,
                    'label' => $phone['label'] ?? null,
                    'is_default' => $phoneIndex === 0,
                ]);
            }

            $supplier->bankAccounts()->delete();
            foreach ($bankAccounts as $accountIndex => $account) {
                SupplierBankAccount::create([
                    'supplier_id' => $supplier->getKey(),
                    'bank_name' => $account['bank_name'],
                    'account_holder' => $account['account_holder'],
                    'account_number' => $account['account_number'],
                    'card_number' => $account['card_number'],
                    'sheba_number' => $account['sheba_number'],
                    'is_default' => $accountIndex === 0,
                ]);
            }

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

            (new SupplierProfileCompleteness)->sync($supplier);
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
                'legal_name' => 'شرکت چاپ و بسته‌بندی آرین',
                'contact_name' => 'علی رضایی',
                'head_office_address' => 'تهران، خیابان نمونه، پلاک ۱',
                'registration_number' => '123456',
                'national_id' => '10101010101',
                'economic_code' => '201010101010',
                'warehouse_address' => 'تهران، شهرک صنعتی نمونه',
                'landline' => '021-12345678',
                'financial_manager_name' => 'رضا کریمی',
                'financial_manager_mobile' => '09120001003',
                'email' => 'arian@supplier.test',
                'supplier_sepidar_code' => 'SEP-1001',
                'phones' => [
                    ['type' => 'phone', 'number' => '09120001001', 'label' => 'مدیر'],
                    ['type' => 'fixed', 'number' => '021-12345678', 'extension' => '101', 'label' => 'فروش'],
                ],
                'bank_accounts' => [
                    ['bank_name' => 'بانک ملت', 'account_holder' => 'شرکت چاپ و بسته‌بندی آرین', 'account_number' => '1234567890', 'card_number' => '6037991234567890', 'sheba_number' => 'IR123456789012345678901234'],
                ],
                'categories' => ['بازرگانی'],
                'work_areas' => ['چاپ و شخصی‌سازی', 'جعبه و بسته‌بندی'],
                'connected_goods' => ['cardboard-box-khakestari', 'fluke-narenji', 'hardbox-meshki', 'envelope-sefid'],
            ],
            [
                'nature' => 'legal',
                'legal_name' => 'کارخانه بسته‌بندی پارس',
                'contact_name' => 'حسین نوری',
                'head_office_address' => 'کرج، بلوار صنعت، پلاک ۲',
                'registration_number' => '654321',
                'national_id' => '20202020202',
                'economic_code' => '202020202020',
                'warehouse_address' => 'کرج، شهرک صنعتی پارس',
                'landline' => '026-12345678',
                'financial_manager_name' => 'امیر حسینی',
                'financial_manager_mobile' => '09120002003',
                'email' => 'pars@supplier.test',
                'supplier_sepidar_code' => 'SEP-1002',
                'phones' => [
                    ['type' => 'phone', 'number' => '09120002001', 'label' => 'مدیر'],
                ],
                'bank_accounts' => [
                    ['bank_name' => 'بانک صادرات', 'account_holder' => 'کارخانه بسته‌بندی پارس', 'account_number' => '2234567890', 'card_number' => '6037992234567890', 'sheba_number' => 'IR223456789012345678901234'],
                ],
                'categories' => ['بازرگانی'],
                'work_areas' => ['جعبه و بسته‌بندی'],
                'connected_goods' => ['cardboard-box-khakestari', 'fluke-narenji', 'hardbox-meshki', 'envelope-sefid'],
            ],
            [
                'nature' => 'natural',
                'supplier_name' => 'زهرا موسوی',
                'contact_name' => 'زهرا موسوی',
                'head_office_address' => 'اصفهان، خیابان نوین، پلاک ۳',
                'registration_number' => '112233',
                'national_code' => '3030303030',
                'economic_code' => '303030303030',
                'warehouse_address' => 'اصفهان، شهرک صنعتی نوین',
                'landline' => '031-12345678',
                'financial_manager_name' => 'زهرا موسوی',
                'financial_manager_mobile' => '09120003003',
                'email' => 'novin@supplier.test',
                'supplier_sepidar_code' => 'SEP-1003',
                'phones' => [
                    ['type' => 'phone', 'number' => '09120003001', 'label' => 'مدیر'],
                ],
                'bank_accounts' => [
                    ['bank_name' => 'بانک ملی', 'account_holder' => 'زهرا موسوی', 'account_number' => '3234567890', 'card_number' => '6037993234567890', 'sheba_number' => 'IR323456789012345678901234'],
                ],
                'categories' => ['بازرگانی'],
                'work_areas' => ['چاپ و شخصی‌سازی'],
                'connected_goods' => ['plaque-zard', 'keychain-khakestari', 'medal-zard', 'banderole-ghermez', 'label-abi', 'business-card-sefid', 'postcard-zard'],
            ],
            [
                'nature' => 'legal',
                'legal_name' => 'صنایع دستی آرا',
                'contact_name' => 'محمد کریمی',
                'head_office_address' => 'شیراز، خیابان دستی، پلاک ۴',
                'registration_number' => '445566',
                'national_id' => '40404040404',
                'economic_code' => '404040404040',
                'warehouse_address' => 'شیراز، شهرک صنایع دستی',
                'landline' => '071-12345678',
                'financial_manager_name' => 'بهرام احمدی',
                'financial_manager_mobile' => '09120004003',
                'email' => 'ara@supplier.test',
                'supplier_sepidar_code' => 'SEP-1004',
                'phones' => [
                    ['type' => 'phone', 'number' => '09120004001', 'label' => 'مدیر'],
                ],
                'bank_accounts' => [
                    ['bank_name' => 'بانک تجارت', 'account_holder' => 'صنایع دستی آرا', 'account_number' => '4234567890', 'card_number' => '6037994234567890', 'sheba_number' => 'IR423456789012345678901234'],
                ],
                'categories' => ['بازرگانی'],
                'work_areas' => ['صنایع‌دستی و محصولات هنری'],
                'connected_goods' => ['photo-frame-sefid', 'ceramic-pot-sefid', 'decorative-statue-khakestari', 'fabric-bracelet-abi'],
            ],
            [
                'nature' => 'legal',
                'legal_name' => 'چاپخانه دیجیتال مهر',
                'contact_name' => 'کاوه شریفی',
                'head_office_address' => 'تهران، خیابان مهر، پلاک ۵',
                'registration_number' => '778899',
                'national_id' => '50505050505',
                'economic_code' => '505050505050',
                'warehouse_address' => 'تهران، شهرک چاپ',
                'landline' => '021-22345678',
                'financial_manager_name' => 'فرهاد مرادی',
                'financial_manager_mobile' => '09120005003',
                'email' => 'mehr@supplier.test',
                'supplier_sepidar_code' => 'SEP-1005',
                'phones' => [
                    ['type' => 'phone', 'number' => '09120005001', 'label' => 'مدیر'],
                ],
                'bank_accounts' => [
                    ['bank_name' => 'بانک پاسارگاد', 'account_holder' => 'چاپخانه دیجیتال مهر', 'account_number' => '5234567890', 'card_number' => '6037995234567890', 'sheba_number' => 'IR523456789012345678901234'],
                ],
                'categories' => ['بازرگانی'],
                'work_areas' => ['چاپ و شخصی‌سازی'],
                'connected_goods' => ['banderole-ghermez', 'label-abi', 'business-card-sefid', 'postcard-zard'],
            ],
            [
                'nature' => 'natural',
                'supplier_name' => 'مهدی کاظمی',
                'contact_name' => 'مهدی کاظمی',
                'head_office_address' => 'تبریز، خیابان آجیل، پلاک ۶',
                'registration_number' => '998877',
                'national_code' => '6060606060',
                'economic_code' => '606060606060',
                'warehouse_address' => 'تبریز، شهرک مواد غذایی',
                'landline' => '041-12345678',
                'financial_manager_name' => 'مهدی کاظمی',
                'financial_manager_mobile' => '09120006003',
                'email' => 'nuts@supplier.test',
                'supplier_sepidar_code' => 'SEP-1006',
                'phones' => [
                    ['type' => 'phone', 'number' => '09120006001', 'label' => 'مدیر'],
                ],
                'bank_accounts' => [
                    ['bank_name' => 'بانک کشاورزی', 'account_holder' => 'مهدی کاظمی', 'account_number' => '6234567890', 'card_number' => '6037996234567890', 'sheba_number' => 'IR623456789012345678901234'],
                ],
                'categories' => ['بازرگانی'],
                'work_areas' => ['مواد غذایی و نوشیدنی'],
                'connected_goods' => ['paper-cup-sefid', 'paper-plate-sefid', 'paper-napkin-sefid'],
            ],
            [
                'nature' => 'legal',
                'legal_name' => 'بسته‌بندی سبز',
                'contact_name' => 'بابک نیکخواه',
                'head_office_address' => 'مشهد، خیابان سبز، پلاک ۷',
                'registration_number' => '334455',
                'national_id' => '70707070707',
                'economic_code' => '707070707070',
                'warehouse_address' => 'مشهد، شهرک صنعتی سبز',
                'landline' => '051-12345678',
                'financial_manager_name' => 'آرش قاسمی',
                'financial_manager_mobile' => '09120007003',
                'email' => 'green@supplier.test',
                'supplier_sepidar_code' => 'SEP-1007',
                'phones' => [
                    ['type' => 'phone', 'number' => '09120007001', 'label' => 'مدیر'],
                ],
                'bank_accounts' => [
                    ['bank_name' => 'بانک رفاه', 'account_holder' => 'بسته‌بندی سبز', 'account_number' => '7234567890', 'card_number' => '6037997234567890', 'sheba_number' => 'IR723456789012345678901234'],
                ],
                'categories' => ['بازرگانی'],
                'work_areas' => ['جعبه و بسته‌بندی'],
                'connected_goods' => ['cardboard-box-khakestari'],
            ],
        ];
    }
}
