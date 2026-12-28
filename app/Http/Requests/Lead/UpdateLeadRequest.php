<?php

namespace App\Http\Requests\Lead;

use App\Http\Requests\Lead\Concerns\ValidatesContactPhone;
use App\Rules\JalaliDate;
use App\Rules\ValidLeadOption;
use App\Rules\ValidOtherValues;
use App\Support\IranianFormats;
use Illuminate\Foundation\Http\FormRequest;

class UpdateLeadRequest extends FormRequest
{
    use ValidatesContactPhone;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'organization_name' => ['nullable', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'industry' => ['nullable', new ValidLeadOption('industry')],
            'full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'organizational_unit' => ['nullable', new ValidLeadOption('organizational_unit')],
            'organizational_position' => ['nullable', new ValidLeadOption('organizational_position')],
            'phone' => ['sometimes', 'required', 'string', 'regex:'.IranianFormats::PHONE],
            'email' => ['nullable', 'email', 'max:255'],
            'input_source_id' => ['nullable', 'integer', 'exists:input_sources,id'],
            'lead_type' => ['nullable', new ValidLeadOption('lead_type')],
            'interaction_type' => ['nullable', new ValidLeadOption('interaction_type')],
            'request_title' => ['nullable', 'string'],
            'referrer_name' => ['nullable', 'string', 'max:255'],
            'referrer_phone' => ['nullable', 'string', 'regex:'.IranianFormats::MOBILE],
            'other_channel_name' => ['nullable', 'string', 'max:255'],
            'other_values' => ['nullable', 'array', new ValidOtherValues],

            'order_size' => ['nullable', new ValidLeadOption('order_size')],
            'purchase_intent' => ['nullable', new ValidLeadOption('purchase_intent')],
            'total_budget' => ['nullable', 'numeric', 'min:0'],
            'purchase_volume' => ['nullable', 'numeric', 'min:0'],
            'connection_type' => ['nullable', new ValidLeadOption('connection_type')],
            'showroom_slot_id' => ['nullable', 'integer', 'exists:showroom_slots,id'],
            'customer_site_suggested_date' => ['nullable', new JalaliDate],
            'customer_site_suggested_time' => ['nullable', 'string', 'max:10'],
            'customer_site_address' => ['nullable', 'string'],
            'request_category_id' => ['nullable', 'integer', 'exists:lead_categories,id'],
        ] + $this->contactPhoneRules();
    }
}
