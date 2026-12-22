<?php

namespace App\Rules;

use App\Models\Admin;
use App\Support\LeadAccess;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class LeadAssigneeEligible implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $admin = Admin::find($value);

        if (! $admin || ! LeadAccess::isAssignableProspector($admin)) {
            $fail('این کاربر قابل تخصیص به سرنخ نیست.');
        }
    }
}
