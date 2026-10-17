<?php

namespace App\Http\Requests\ShowroomSlot;

use App\Enums\ShowroomRuleBehavior;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateShowroomRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['priority', 'is_active'] as $key) {
            if ($this->has($key) && $this->input($key) === null) {
                $this->offsetUnset($key);
            }
        }
    }

    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:255'],
            'start_date' => ['sometimes', 'required', 'string', 'max:20'],
            'end_date' => ['nullable', 'string', 'max:20'],
            'weekday' => ['nullable', 'integer', 'between:0,6'],
            'start_time' => ['nullable', 'string', 'max:5'],
            'end_time' => ['nullable', 'string', 'max:5'],
            'behavior' => ['sometimes', Rule::enum(ShowroomRuleBehavior::class)],
            'priority' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
