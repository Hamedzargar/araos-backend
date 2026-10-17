<?php

namespace App\Http\Requests\Lead;

use App\Enums\PreferredInteractionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ScheduleLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'suggested_date' => ['nullable', 'string', 'max:20'],
            'suggested_time' => ['nullable', 'string', 'max:10'],
            'customer_address' => ['nullable', 'string'],
            'showroom_slot_id' => ['nullable', 'required_if:preferred_interaction_type,showroom', 'integer', 'exists:showroom_slots,id'],
            'preferred_interaction_type' => ['nullable', Rule::enum(PreferredInteractionType::class)],
        ];
    }
}
