<?php

namespace App\Http\Requests\ShowroomSlot;

use App\Enums\ShowroomSlotStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateShowroomSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('status') && $this->input('status') === null) {
            $this->offsetUnset('status');
        }
    }

    public function rules(): array
    {
        return [
            'date' => ['sometimes', 'required', 'string', 'max:20'],
            'start_time' => ['sometimes', 'required', 'string', 'max:10'],
            'end_time' => ['sometimes', 'required', 'string', 'max:10'],
            'status' => ['nullable', Rule::enum(ShowroomSlotStatus::class)],
        ];
    }
}
