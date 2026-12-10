<?php

namespace App\Http\Requests\Lead;

use App\Enums\OrderSize;
use App\Enums\PreferredInteractionType;
use App\Enums\PurchaseIntent;
use App\Rules\JalaliDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompleteLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'order_size' => ['nullable', Rule::enum(OrderSize::class)],
            'purchase_intent' => ['nullable', Rule::enum(PurchaseIntent::class)],
            'connection_type' => ['nullable', Rule::enum(PreferredInteractionType::class)],
            'showroom_slot_id' => ['nullable', 'required_if:connection_type,showroom', 'integer', 'exists:showroom_slots,id'],

            'total_budget' => ['nullable', 'numeric', 'min:0'],
            'purchase_volume' => ['nullable', 'numeric', 'min:0'],

            'customer_site_suggested_date' => ['nullable', new JalaliDate],
            'customer_site_suggested_time' => ['nullable', 'string', 'max:10'],
            'customer_site_address' => ['nullable', 'string'],
        ];
    }
}
