<?php

namespace Database\Seeders;

use App\Models\Supplier;
use Illuminate\Database\Seeder;

class SupplierSeeder extends Seeder
{
    public function run(): void
    {
        $suppliers = [
            ['name' => 'تأمین‌کننده نمونه ۱', 'legal_name' => 'شرکت چاپ نمونه', 'email' => 'supplier1@example.com', 'phone' => '09120000001'],
            ['name' => 'تأمین‌کننده نمونه ۲', 'legal_name' => 'کارخانه بسته‌بندی', 'email' => 'supplier2@example.com', 'phone' => '09120000002'],
            ['name' => 'تأمین‌کننده نمونه ۳', 'legal_name' => 'تولیدکننده برندینگ', 'email' => 'supplier3@example.com', 'phone' => '09120000003'],
        ];

        foreach ($suppliers as $supplier) {
            Supplier::firstOrCreate(
                ['email' => $supplier['email']],
                $supplier
            );
        }
    }
}
