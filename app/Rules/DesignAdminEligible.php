<?php

namespace App\Rules;

use App\Models\Admin;
use App\Support\DesignAccess;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class DesignAdminEligible implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $admin = Admin::find($value);

        if (! $admin || ! DesignAccess::isEligibleAdmin($admin)) {
            $fail('کاربر انتخاب‌شده باید دسترسی مدیریت پروژه‌های طراحی (حداقل تسک‌های خودش) را داشته باشد.');
        }
    }
}
