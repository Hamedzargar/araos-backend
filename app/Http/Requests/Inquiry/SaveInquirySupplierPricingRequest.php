<?php

namespace App\Http\Requests\Inquiry;

use Illuminate\Foundation\Http\FormRequest;

class SaveInquirySupplierPricingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'can_supply' => ['required', 'boolean'],
            'offered_price' => ['required_if:can_supply,true', 'numeric', 'min:0'],
            'unit_of_measure_id' => ['required_if:can_supply,true', 'integer', 'exists:unit_of_measures,id'],
            'lead_time_ranges' => ['required_if:can_supply,true', 'array', 'min:1'],
            'lead_time_ranges.*.max_quantity' => ['nullable', 'integer', 'min:0'],
            'lead_time_ranges.*.normal_days' => ['required', 'integer', 'min:0'],
            'lead_time_ranges.*.vip_days' => ['required', 'integer', 'min:0'],
            'price_ttl' => ['required_if:can_supply,true', 'string'],
            'notes' => ['nullable', 'string'],
            'not_suppliable_reason' => ['required_if:can_supply,false', 'nullable', 'string'],
        ];
    }
}
