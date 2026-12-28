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
            ['context' => 'lead', 'title' => 'اطلاعات تماس نامعتبر است'],
            ['context' => 'lead', 'title' => 'بودجه کافی ندارد'],
            ['context' => 'lead', 'title' => 'نیاز واقعی ندارد'],
            ['context' => 'lead', 'title' => 'خارج از حوزه فعالیت ماست'],
            ['context' => 'lead', 'title' => 'مشتری منصرف شد'],
            ['context' => 'lead', 'title' => 'عدم پاسخگویی مشتری'],
            // Lead — 3-1 not interested (informational, not a rejection): product-related
            ['context' => 'lead_not_interested', 'title' => 'محصولات تنوع ندارد'],
            ['context' => 'lead_not_interested', 'title' => 'قیمت محصولات مناسب نیست'],
            ['context' => 'lead_not_interested', 'title' => 'کیفیت محصولات مناسب نیست'],
            ['context' => 'lead_not_interested', 'title' => 'محصولات مورد نیاز موجود نیست'],
            ['context' => 'lead_not_interested', 'title' => 'محصولات با نیاز مشتری مطابقت ندارد'],
            ['context' => 'lead_not_interested', 'title' => 'حداقل سفارش محصولات بالاست'],
            ['context' => 'lead_not_interested', 'title' => 'زمان تحویل محصولات مناسب نیست'],
            ['context' => 'lead_not_interested', 'title' => 'مشتری فعلاً تصمیم به خرید ندارد'],
            ['context' => 'lead_not_interested', 'title' => 'محصول مشابه از برند دیگر انتخاب کرده'],
            ['context' => 'lead_not_interested', 'title' => 'شرایط فعلی خرید فراهم نیست'],
            ['context' => 'customer', 'title' => 'اطلاعات شرکت ناقص است'],
            ['context' => 'customer', 'title' => 'مدارک شرکت معتبر نیست'],
            ['context' => 'customer', 'title' => 'سابقه اعتباری نامطلوب است'],
            ['context' => 'customer', 'title' => 'خارج از حوزه فعالیت ماست'],
            ['context' => 'payment', 'title' => 'مبلغ پرداخت با مبلغ سفارش مطابقت ندارد'],
            ['context' => 'payment', 'title' => 'رسید پرداخت نامعتبر است'],
            ['context' => 'payment', 'title' => 'اطلاعات چک ناقص است'],
            ['context' => 'payment', 'title' => 'پرداخت توسط مشتری تایید نشده است'],
            ['context' => 'pre_invoice', 'title' => 'انصراف مشتری'],
            ['context' => 'pre_invoice', 'title' => 'عدم تایید مالی'],
            ['context' => 'pre_invoice', 'title' => 'عدم تایید مشتری'],
            ['context' => 'pre_invoice', 'title' => 'تغییر شرایط سفارش'],
            // Production stop reasons
            ['context' => 'production_stop', 'title' => 'خرابی ابزار/تجهیزات'],
            ['context' => 'production_stop', 'title' => 'کمبود مواد اولیه'],
            ['context' => 'production_stop', 'title' => 'مشکل کیفی'],
            ['context' => 'production_stop', 'title' => 'کمبود نیروی انسانی'],
            ['context' => 'production_stop', 'title' => 'دلیل دیگر'],
            // Credit reasons
            ['context' => 'credit', 'title' => 'اطلاعات اعتباری ناقص است'],
            ['context' => 'credit', 'title' => 'سابقه اعتباری نامطلوب است'],
            ['context' => 'credit', 'title' => 'مبلغ درخواستی قابل تایید نیست'],
            ['context' => 'credit', 'title' => 'مدارک امضا شده معتبر نیست'],
            // Supply order — design files step
            ['context' => 'supply_order_design', 'title' => 'فایل چاپی نامعتبر است'],
            ['context' => 'supply_order_design', 'title' => 'کیفیت فایل مناسب نیست'],
            ['context' => 'supply_order_design', 'title' => 'ابعاد/مشخصات با سفارش مطابقت ندارد'],
            // Supply order — feasibility step
            ['context' => 'supply_order', 'title' => 'امکان تامین در موعد پروژه نیست'],
            ['context' => 'supply_order', 'title' => 'موجودی کافی نیست'],
            ['context' => 'supply_order', 'title' => 'قیمت قابل تامین نیست'],
        ];

        foreach ($reasons as $reason) {
            RejectionReason::firstOrCreate(
                ['context' => $reason['context'], 'title' => $reason['title']],
                ['is_active' => true]
            );
        }

        $notInterestedTitles = array_column(
            array_filter($reasons, fn (array $reason) => $reason['context'] === 'lead_not_interested'),
            'title'
        );

        RejectionReason::query()
            ->where('context', 'lead_not_interested')
            ->whereNotIn('title', $notInterestedTitles)
            ->update(['is_active' => false]);
    }
}
