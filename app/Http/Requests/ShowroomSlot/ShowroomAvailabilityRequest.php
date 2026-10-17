<?php

namespace App\Http\Requests\ShowroomSlot;

use App\Support\JalaliDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class ShowroomAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'string', $this->jalaliDateRule()],
            'days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ];
    }

    protected function jalaliDateRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            try {
                $carbon = JalaliDate::toGregorian((string) $value, 'Y/m/d');
            } catch (\Throwable) {
                $fail('تاریخ شروع نامعتبر است.');

                return;
            }

            if (JalaliDate::toJalali($carbon, 'Y/m/d') !== (string) $value) {
                $fail('تاریخ شروع نامعتبر است.');
            }
        };
    }
}
