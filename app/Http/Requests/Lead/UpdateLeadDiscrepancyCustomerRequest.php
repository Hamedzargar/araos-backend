<?php

namespace App\Http\Requests\Lead;

use App\Http\Requests\Lead\Concerns\ValidatesContactPhone;
use App\Models\Lead;
use App\Rules\JalaliDate;
use App\Rules\ValidLeadOption;
use App\Rules\ValidOtherValues;
use App\Support\IranianFormats;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLeadDiscrepancyCustomerRequest extends FormRequest
{
    use ValidatesContactPhone;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $lead = $this->route('lead');
        $contactUserId = $lead instanceof Lead ? $lead->customerUser?->user_id : null;

        return [
            // sady: نام شرکت و واحد سازمانی برای اصلاح در مغایرت باز است اما legal_name همچنان قفل است
            'trade_name' => ['nullable', 'string', 'max:255'],
            'legal_name' => ['prohibited'],
            'organization_name' => ['prohibited'],
            'organizational_unit' => ['nullable', new ValidLeadOption('organizational_unit')],

            // Contact (Funnel 1-1)
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'regex:'.IranianFormats::PHONE],
            'organizational_position' => ['required', new ValidLeadOption('organizational_position')],
            'contact_email' => [
                'nullable', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($contactUserId),
            ],
            'phone_type' => ['nullable', Rule::in(['phone', 'fixed'])],
            'other_values' => ['nullable', 'array', new ValidOtherValues],

            // Customer + default address (Funnel 1-1)
            'industry' => ['required', new ValidLeadOption('industry')],
            'other_industry' => [
                'nullable',
                new ValidLeadOption('industry'),
                Rule::requiredIf(fn () => $this->input('industry') === 'other'),
            ],
            'number_of_employees' => ['nullable', 'integer', 'min:0'],
            'organization_email' => ['nullable', 'email', 'max:255'],
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'address_detail' => ['required', 'string'],
            'address_name' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'regex:'.IranianFormats::POSTAL_CODE],

            // Lead creation info
            'input_source_id' => ['nullable', 'integer', 'exists:input_sources,id'],
            'lead_type' => ['nullable', new ValidLeadOption('lead_type')],
            'interaction_type' => ['nullable', new ValidLeadOption('interaction_type')],
            'referrer_name' => ['nullable', 'string', 'max:255'],
            'referrer_phone' => ['nullable', 'string', 'regex:'.IranianFormats::MOBILE],
            'other_channel_name' => ['nullable', 'string', 'max:255'],

            // Funnel 2-1
            'order_size' => ['required', new ValidLeadOption('order_size')],
            'purchase_intent' => ['nullable', new ValidLeadOption('purchase_intent')],
            'request_category_id' => ['nullable', 'integer', 'exists:lead_categories,id'],
            'request_title' => ['required', 'string'],

            // Funnel 2-2
            'connection_type' => ['nullable', new ValidLeadOption('connection_type')],
            'customer_site_suggested_date' => ['nullable', new JalaliDate],
            'customer_site_suggested_time' => ['nullable', 'string', 'max:10'],
            'customer_site_address' => ['nullable', 'string'],
            'showroom_slot_id' => [
                'nullable',
                'required_if:connection_type,showroom',
                'integer',
                'exists:showroom_slots,id',
            ],
        ] + $this->contactPhoneRules();
    }
}
