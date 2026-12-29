<?php

namespace App\Rules;

use App\Models\Admin;
use App\Support\SupplyAccess;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SupplyAdminMatchesPrinted implements ValidationRule
{
    public function __construct(private readonly bool $isPrintedOnly) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $admin = Admin::find($value);

        if (! $admin || ! $admin->is_active) {
            $fail('کاربر انتخاب‌شده فعال نیست.');

            return;
        }

        if (SupplyAccess::isSuperAdmin($admin)) {
            $fail('مدیر ارشد نمی‌تواند به‌عنوان مسئول تامین‌کننده انتخاب شود.');

            return;
        }

        $permissions = SupplyAccess::permissionNames($admin);

        if ($this->isPrintedOnly) {
            if (! $permissions->contains(SupplyAccess::PRINTED_OFFICER)) {
                $fail('برای تامین‌کننده چاپی، فقط کارشناس چاپ قابل انتخاب است.');
            }

            return;
        }

        if (! $permissions->contains(SupplyAccess::OFFICER)
            || $permissions->contains(SupplyAccess::PRINTED_OFFICER)) {
            $fail('برای تامین‌کننده کالای عمومی، فقط کارشناس تامین (بدون دسترسی چاپ) قابل انتخاب است.');
        }
    }
}
