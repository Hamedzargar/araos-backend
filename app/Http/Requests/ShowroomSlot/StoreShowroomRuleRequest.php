<?php

namespace App\Http\Requests\ShowroomSlot;

use App\Enums\ShowroomRuleBehavior;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreShowroomRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'priority' => $this->input('priority') ?? 0,
            'is_active' => $this->input('is_active') ?? true,
        ]);
    }

    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:255'],
            'start_date' => ['required', 'string', 'max:20'],
            'end_date' => ['nullable', 'string', 'max:20'],
            'weekday' => ['nullable', 'integer', 'between:0,6'],
            'start_time' => ['nullable', 'string', 'max:5'],
            'end_time' => ['nullable', 'string', 'max:5'],
            'behavior' => ['required', Rule::enum(ShowroomRuleBehavior::class)],
            'priority' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
