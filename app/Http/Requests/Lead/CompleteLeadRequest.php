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
            // Required to consider the lead data complete.
            'order_size' => ['nullable', Rule::enum(OrderSize::class)],
            'purchase_intent' => ['nullable', Rule::enum(PurchaseIntent::class)],
            'preferred_interaction_type' => ['nullable', Rule::enum(PreferredInteractionType::class)],
            // Showroom requires a slot.
            'showroom_slot_id' => ['nullable', 'required_if:preferred_interaction_type,showroom', 'integer', 'exists:showroom_slots,id'],

            // Optional qualification detail.
            'total_budget' => ['nullable', 'numeric', 'min:0'],
            'purchase_volume' => ['nullable', 'numeric', 'min:0'],
            'lead_goal' => ['nullable', 'string'],
            'occasion' => ['nullable', 'string'],
            'time_lead_needs_to_order' => ['nullable', 'string'],

            // Optional customer-site scheduling.
            'customer_site_suggested_date' => ['nullable', new JalaliDate],
            'customer_site_suggested_time' => ['nullable', 'string', 'max:10'],
            'customer_site_address' => ['nullable', 'string'],

            'requested_products' => ['nullable', 'array'],
            'requested_products.*.bundle_id' => ['required', 'integer', 'exists:bundles,id'],
            'requested_products.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'requested_products.*.bundle_needed_date' => ['nullable', new JalaliDate],
        ];
    }
}
