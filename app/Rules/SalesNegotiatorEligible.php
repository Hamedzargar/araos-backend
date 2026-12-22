<?php

namespace App\Rules;

use App\Models\Admin;
use App\Support\SaleAccess;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SalesNegotiatorEligible implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $admin = Admin::find($value);

        if (! $admin || ! SaleAccess::isAssignableNegotiator($admin)) {
            $fail('این کاربر قابل تخصیص به جلسه فروش نیست.');
        }
    }
}
