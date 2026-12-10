<?php

namespace App\Http\Requests\Lead;

use App\Enums\Industry;
use App\Enums\LeadStage;
use App\Enums\OrderSize;
use App\Enums\OrganizationalPosition;
use App\Enums\PreferredInteractionType;
use App\Enums\PurchaseIntent;
use App\Http\Requests\Lead\Concerns\ValidatesContactPhone;
use App\Models\Lead;
use App\Rules\JalaliDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdvanceLeadRequest extends FormRequest
{
    use ValidatesContactPhone;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $lead = $this->route('lead');
        $stage = $lead instanceof Lead ? $lead->stage : null;
        $isFunnel11 = $stage === LeadStage::Funnel11;
        $isFunnel21 = $stage === LeadStage::Funnel21;
        $isFunnel31 = $stage === LeadStage::Funnel31;
        $isFunnel32 = $stage === LeadStage::Funnel32;
        $customerLocked = $lead instanceof Lead && $lead->customer_locked;
        $contactUserId = $lead instanceof Lead ? $lead->customerUser?->user_id : null;

        $required = $isFunnel11 ? 'required' : 'nullable';
        $customerRequired = ($isFunnel11 && ! $customerLocked) ? 'required' : 'nullable';

        return [
            // 1-1 -> 2-1: contact / customer / address
            'phone' => [
                $required, 'string', 'max:30',
                Rule::unique('users', 'phone_number')->ignore($contactUserId),
            ],
            'organizational_position' => [$required, Rule::enum(OrganizationalPosition::class)],
            'contact_email' => [
                'nullable', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($contactUserId),
            ],
            'industry' => [$customerRequired, Rule::enum(Industry::class)],
            'other_industry' => [
                'nullable',
                Rule::enum(Industry::class),
                Rule::requiredIf(fn () => $isFunnel11 && ! $customerLocked && $this->input('industry') === Industry::Other->value),
            ],
            'organization_size' => [$customerRequired, Rule::enum(OrderSize::class)],
            'number_of_employees' => ['nullable', 'integer', 'min:0'],
            'organization_email' => ['nullable', 'email', 'max:255'],
            'city_id' => [$customerRequired, 'integer', 'exists:cities,id'],
            'address_detail' => [$customerRequired, 'string'],
            'address_name' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:20'],

            // 2-1 -> 2-2
            'order_size' => [Rule::requiredIf($isFunnel21), 'nullable', Rule::enum(OrderSize::class)],
            'purchase_intent' => ['nullable', Rule::enum(PurchaseIntent::class)],
            'request_category_id' => ['nullable', 'integer', 'exists:lead_categories,id'],
            'request_title' => [Rule::requiredIf($isFunnel21), 'nullable', 'string'],

            // 2-2 -> 3-1
            'connection_type' => ['nullable', Rule::enum(PreferredInteractionType::class)],
            'customer_site_suggested_date' => ['nullable', new JalaliDate],
            'customer_site_suggested_time' => ['nullable', 'string', 'max:10'],
            'customer_site_address' => ['nullable', 'string'],
            'showroom_slot_id' => ['nullable', 'integer', 'exists:showroom_slots,id'],

            // 3-1 -> 3-2
            'not_interested_reason_id' => [
                'nullable', 'integer',
                Rule::exists('rejection_reasons', 'id')->where('context', 'lead_not_interested'),
            ],
            'not_interested_notes' => ['nullable', 'string'],
            'information_discrepancy' => ['nullable', 'boolean'],
            'information_discrepancy_notes' => [
                'nullable', 'string', 'max:2000',
                Rule::requiredIf(fn () => $isFunnel31 && $this->boolean('information_discrepancy')),
            ],

            // 3-2 -> 4
            'purchase_volume' => [Rule::requiredIf($isFunnel32), 'nullable', 'numeric', 'min:0'],
            'total_budget' => [Rule::requiredIf($isFunnel32), 'nullable', 'numeric', 'min:0'],
        ] + $this->contactPhoneRules();
    }
}
