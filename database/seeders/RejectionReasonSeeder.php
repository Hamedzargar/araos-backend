<?php

namespace Database\Seeders;

use App\Models\RejectionReason;
use Illuminate\Database\Seeder;

class RejectionReasonSeeder extends Seeder
{
    public function run(): void
    {
        $reasons = [
            ['context' => 'supplier', 'title' => 'اطلاعات ناقص است'],
            ['context' => 'supplier', 'title' => 'مدارک معتبر نیست'],
            ['context' => 'supplier', 'title' => 'قیمت مناسب نیست'],
            ['context' => 'supplier', 'title' => 'سابقه همکاری نامطلوب'],
            ['context' => 'contract', 'title' => 'شرایط قرارداد نامطلوب'],
            ['context' => 'contract', 'title' => 'مدارک قرارداد ناقص است'],
            ['context' => 'contract', 'title' => 'تغییرات خارج از محدوده مجاز'],
            ['context' => 'inquiry', 'title' => 'قیمت پیشنهادی بالاتر از سقف مجاز است'],
            ['context' => 'inquiry', 'title' => 'زمان تحویل نامناسب است'],
            ['context' => 'inquiry', 'title' => 'مشخصات فنی منطبق نیست'],
            ['context' => 'inquiry', 'title' => 'تأمین‌کننده قادر به تأمین نیست'],
            ['context' => 'inquiry', 'title' => 'مدارک و مستندات ناقص است'],
        ];

        foreach ($reasons as $reason) {
            RejectionReason::firstOrCreate(
                ['context' => $reason['context'], 'title' => $reason['title']],
                ['is_active' => true]
            );
        }
    }
}
