<?php

namespace App\Http\Requests\LeadOption;

use App\Support\LeadOptionDefaults;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeadOptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(LeadOptionDefaults::TYPES)],
            'key' => [
                'nullable', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/',
                Rule::unique('lead_options', 'key')->where('type', $this->input('type')),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === 'other') {
                        $fail('کلید other رزرو شده است؛ برای امتیاز «سایر» از other_score استفاده کنید.');
                    }
                },
            ],
            'label' => ['required', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'score' => ['nullable', 'integer', 'min:0', 'max:10'],
        ];
    }
}
