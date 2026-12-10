<?php

namespace Database\Seeders;

use App\Models\InputSource;
use Illuminate\Database\Seeder;

class InputSourceSeeder extends Seeder
{
    public function run(): void
    {
        $sources = [
            ['name' => 'اینستاگرام', 'description' => 'لیدهای ورودی از طریق دایرکت، کامنت و تبلیغات اینستاگرام'],
            ['name' => 'وب‌سایت', 'description' => 'ثبت درخواست از طریق فرم‌های تماس و صفحات وب‌سایت'],
            ['name' => 'گوگل', 'description' => 'ورودی از طریق جستجوی گوگل و کمپین‌های گوگل ادز'],
            ['name' => 'تلگرام', 'description' => 'لیدهای ورودی از کانال‌ها، گروه‌ها و ربات تلگرام'],
            ['name' => 'واتساپ', 'description' => 'تماس و پیام‌های ورودی از واتساپ'],
            ['name' => 'لینکدین', 'description' => 'ورودی از طریق پست‌ها، پیام‌ها و کمپین‌های لینکدین'],
            ['name' => 'نمایشگاه و رویداد', 'description' => 'لیدهای جمع‌آوری‌شده در نمایشگاه‌ها، همایش‌ها و رویدادها'],
            ['name' => 'معرفی مشتریان', 'description' => 'معرفی از سوی مشتریان فعلی و شبکه همکاران', 'requires_referrer' => true],
            ['name' => 'تماس تلفنی', 'description' => 'تماس مستقیم تلفنی با واحد فروش'],
            ['name' => 'بازاریابی ایمیلی', 'description' => 'ورودی از طریق کمپین‌های ایمیلی و خبرنامه'],
            ['name' => 'یوتیوب', 'description' => 'ورودی از طریق ویدیوها و تبلیغات یوتیوب'],
            ['name' => 'سایر', 'description' => 'سایر کانال‌های ورودی که در دسته‌بندی‌های بالا نمی‌گنجد', 'requires_other_name' => true],
        ];

        foreach ($sources as $source) {
            InputSource::firstOrCreate(
                ['name' => $source['name']],
                [
                    'description' => $source['description'],
                    'is_active' => true,
                    'requires_referrer' => $source['requires_referrer'] ?? false,
                    'requires_other_name' => $source['requires_other_name'] ?? false,
                ]
            );
        }
    }
}
