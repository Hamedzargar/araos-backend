<?php

namespace App\Http\Requests\Lead;

use App\Enums\Industry;
use App\Enums\OrderSize;
use App\Enums\OrganizationalPosition;
use App\Enums\OrganizationalUnit;
use App\Enums\PreferredInteractionType;
use App\Enums\PurchaseIntent;
use App\Rules\JalaliDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Contact / organization
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'organization_name' => ['nullable', 'string', 'max:255'],
            'industry' => ['nullable', Rule::enum(Industry::class)],
            'full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'organizational_unit' => ['nullable', Rule::enum(OrganizationalUnit::class)],
            'organizational_position' => ['nullable', Rule::enum(OrganizationalPosition::class)],
            'phone' => ['sometimes', 'required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'input_source_id' => ['nullable', 'integer', 'exists:input_sources,id'],
            'is_outbound' => ['nullable', 'boolean'],

            // Wizard / funnel data (partial save; no stage change)
            'order_size' => ['nullable', Rule::enum(OrderSize::class)],
            'purchase_intent' => ['nullable', Rule::enum(PurchaseIntent::class)],
            'total_budget' => ['nullable', 'numeric', 'min:0'],
            'purchase_volume' => ['nullable', 'numeric', 'min:0'],
            'lead_goal' => ['nullable', 'string'],
            'occasion' => ['nullable', 'string'],
            'time_lead_needs_to_order' => ['nullable', 'string'],
            'preferred_interaction_type' => ['nullable', Rule::enum(PreferredInteractionType::class)],
            'showroom_slot_id' => ['nullable', 'integer', 'exists:showroom_slots,id'],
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
