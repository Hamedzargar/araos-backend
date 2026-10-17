<?php

namespace App\Http\Requests\ShowroomSlot;

use Illuminate\Foundation\Http\FormRequest;

class UpdateShowroomWeekdayHoursRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'days' => ['required', 'array', 'min:1'],
            'days.*.weekday' => ['required', 'integer', 'between:0,6'],
            'days.*.is_open' => ['required', 'boolean'],
            'days.*.start_time' => ['nullable', 'string', 'max:5'],
            'days.*.end_time' => ['nullable', 'string', 'max:5'],
        ];
    }
}
