<?php

namespace App\Rules;

use App\Support\LeadOptions;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidLeadOption implements ValidationRule
{
    public function __construct(protected string $type) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! LeadOptions::isValid($this->type, $value)) {
            $fail('مقدار انتخاب‌شده برای :attribute معتبر نیست.');
        }
    }
}
