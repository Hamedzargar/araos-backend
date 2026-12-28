<?php

namespace App\Http\Requests\Lead\Concerns;

use App\Support\IranianFormats;
use Closure;
use Illuminate\Validation\Rule;

trait ValidatesContactPhone
{
    /**
     * Contact phone rules shared by lead create/update.
     *
     * The primary phone is flat (`phone_type` + `phone` + `phone_extension`);
     * `phones[]` carries any additional numbers for the same contact.
     *
     * @return array<string, mixed>
     */
    protected function contactPhoneRules(): array
    {
        return [
            'phone_type' => ['nullable', Rule::in(['phone', 'fixed'])],
            'phone_extension' => [
                'nullable', 'string', 'regex:'.IranianFormats::EXTENSION,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    if ($this->input('phone_type') !== 'fixed') {
                        $fail('The extension field is only allowed when the phone type is fixed.');
                    }
                },
            ],
            'phones' => ['nullable', 'array'],
            'phones.*.type' => ['required', Rule::in(['phone', 'fixed'])],
            'phones.*.number' => ['required', 'string', 'regex:'.IranianFormats::PHONE],
            'phones.*.extension' => [
                'nullable', 'string', 'regex:'.IranianFormats::EXTENSION,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $index = explode('.', $attribute)[1] ?? null;
                    $type = $index !== null ? $this->input("phones.{$index}.type") : null;

                    if ($type !== 'fixed') {
                        $fail('The extension field is only allowed when the phone type is fixed.');
                    }
                },
            ],
        ];
    }
}
