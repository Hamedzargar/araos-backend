<?php

namespace App\Http\Requests\Lead;

use App\Rules\JalaliDate;
use App\Rules\ValidLeadOption;
use Illuminate\Foundation\Http\FormRequest;

class CompleteLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'order_size' => ['nullable', new ValidLeadOption('order_size')],
            'purchase_intent' => ['nullable', new ValidLeadOption('purchase_intent')],
            'connection_type' => ['nullable', new ValidLeadOption('connection_type')],
            'showroom_slot_id' => ['nullable', 'required_if:connection_type,showroom', 'integer', 'exists:showroom_slots,id'],

            'total_budget' => ['nullable', 'numeric', 'min:0'],
            'purchase_volume' => ['nullable', 'numeric', 'min:0'],

            'customer_site_suggested_date' => ['nullable', new JalaliDate],
            'customer_site_suggested_time' => ['nullable', 'string', 'max:10'],
            'customer_site_address' => ['nullable', 'string'],
        ];
    }
}
