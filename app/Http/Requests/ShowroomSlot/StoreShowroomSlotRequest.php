<?php

namespace App\Http\Requests\ShowroomSlot;

use App\Enums\ShowroomSlotStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreShowroomSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'status' => $this->input('status') ?? ShowroomSlotStatus::Available->value,
        ]);
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'string', 'max:20'],
            'start_time' => ['required', 'string', 'max:10'],
            'end_time' => ['required', 'string', 'max:10'],
            'status' => ['nullable', Rule::enum(ShowroomSlotStatus::class)],
        ];
    }
}
