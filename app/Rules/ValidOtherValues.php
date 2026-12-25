<?php

namespace App\Rules;

use App\Support\LeadOptionDefaults;
use App\Support\LeadOptions;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidOtherValues implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            $fail('مقادیر سایر باید به صورت آبجکت ارسال شوند.');

            return;
        }

        foreach ($value as $type => $text) {
            if (! is_string($type) || ! in_array($type, LeadOptionDefaults::allTypes(), true)) {
                $fail('نوع لیست بازشو در سایر معتبر نیست.');

                return;
            }

            if (! LeadOptions::allowsOther($type)) {
                $fail('ثبت مقدار سایر برای این لیست بازشو مجاز نیست.');

                return;
            }

            if ($text !== null && (! is_string($text) || mb_strlen($text) > 255)) {
                $fail('مقدار سایر باید حداکثر ۲۵۵ کاراکتر باشد.');

                return;
            }
        }
    }
}
