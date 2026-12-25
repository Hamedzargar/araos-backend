<?php

namespace App\Http\Requests\Lead;

use App\Rules\JalaliDate;
use App\Rules\ValidLeadOption;
use Illuminate\Foundation\Http\FormRequest;

class ScheduleLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'connection_type' => ['nullable', new ValidLeadOption('connection_type')],
            'showroom_slot_id' => ['nullable', 'required_if:connection_type,showroom', 'integer', 'exists:showroom_slots,id'],
            'suggested_date' => ['nullable', new JalaliDate],
            'suggested_time' => ['nullable', 'string', 'max:10'],
            'customer_address' => ['nullable', 'string'],
        ];
    }
}
