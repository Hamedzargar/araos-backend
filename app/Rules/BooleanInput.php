<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts the boolean representations understood by `$request->boolean()`
 * (`true`, `false`, `1`, `0`, and their string forms). Laravel's built-in
 * `boolean` rule rejects the strings "true"/"false" that query strings use.
 */
class BooleanInput implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! in_array($value, [true, false, 1, 0, '1', '0', 'true', 'false'], true)) {
            $fail(__('validation.boolean'));
        }
    }
}
