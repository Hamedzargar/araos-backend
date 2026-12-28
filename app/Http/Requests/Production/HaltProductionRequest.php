<?php

namespace App\Http\Requests\Production;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HaltProductionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason_id' => [
                'nullable',
                'integer',
                Rule::exists('rejection_reasons', 'id')
                    ->where('context', 'production_stop')
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
            'reason' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'referred_to' => ['nullable', 'integer', 'exists:admins,id'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! $this->filled('reason_id') && ! $this->filled('reason')) {
                    $validator->errors()->add('reason_id', 'علت توقف الزامی است.');
                }
            },
        ];
    }
}
