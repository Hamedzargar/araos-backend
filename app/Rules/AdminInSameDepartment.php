<?php

namespace App\Rules;

use App\Models\Admin;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The selected admin must share at least one department with the acting admin.
 * Super-admins bypass the check; an acting admin with no departments is not
 * restricted.
 */
class AdminInSameDepartment implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $actor = auth('admin-api')->user();

        if (! $actor instanceof Admin || $actor->hasRole('super-admin')) {
            return;
        }

        $departmentIds = $actor->departments()->pluck('departments.id');

        if ($departmentIds->isEmpty()) {
            return;
        }

        $admin = Admin::find($value);

        if (! $admin) {
            return;
        }

        $sharesDepartment = $admin->departments()
            ->whereIn('departments.id', $departmentIds)
            ->exists();

        if (! $sharesDepartment) {
            $fail('کاربر انتخاب‌شده باید در یکی از دپارتمان‌های شما باشد.');
        }
    }
}
