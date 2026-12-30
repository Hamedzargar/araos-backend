<?php

namespace App\Http\Requests\Lead;

use App\Http\Requests\Lead\Concerns\ValidatesContactPhone;
use App\Models\InputSource;
use App\Rules\ValidLeadOption;
use App\Rules\ValidOtherValues;
use App\Support\IranianFormats;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CorrectColdLeadRequest extends FormRequest
{
    use ValidatesContactPhone;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $source = $this->input_source_id ? InputSource::find($this->input_source_id) : null;
        $requiresReferrer = (bool) $source?->requires_referrer;
        $requiresOther = (bool) $source?->requires_other_name;

        return [
            // sady: حداقل داده لازم برای ورود لید به ارزیابی (اجباری)
            'trade_name' => ['required', 'string', 'max:255'],
            'organizational_unit' => ['required', new ValidLeadOption('organizational_unit')],
            'full_name' => ['required', 'string', 'max:255'],
            'lead_type' => ['required', new ValidLeadOption('lead_type')],
            'interaction_type' => ['required', new ValidLeadOption('interaction_type')],
            'input_source_id' => ['required', 'integer', 'exists:input_sources,id'],
            'referrer_name' => ['nullable', 'string', 'max:255', Rule::requiredIf($requiresReferrer)],
            'referrer_phone' => ['nullable', 'string', 'regex:'.IranianFormats::MOBILE, Rule::requiredIf($requiresReferrer)],
            'other_channel_name' => ['nullable', 'string', 'max:255', Rule::requiredIf($requiresOther)],
            'other_values' => ['nullable', 'array', new ValidOtherValues],
            'notes' => ['required', 'string', 'min:1', 'max:2000'],

            // sady: داده‌های Funnel 1-1 (اختیاری؛ بعد از ارزیابی در Funnel 1 تکمیل می‌شوند)
            'industry' => ['nullable', new ValidLeadOption('industry')],
            'other_industry' => ['nullable', 'string', 'max:255'],
            'number_of_employees' => ['nullable', 'integer', 'min:0'],
            'organization_email' => ['nullable', 'email', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'organizational_position' => ['nullable', new ValidLeadOption('organizational_position')],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'address_detail' => ['nullable', 'string'],
            'address_name' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'regex:'.IranianFormats::POSTAL_CODE],

            // sady: داده‌های Funnel 2-1 (اختیاری؛ بعداً در Funnel 2 تکمیل می‌شوند)
            'order_size' => ['nullable', new ValidLeadOption('order_size')],
            'purchase_intent' => ['nullable', new ValidLeadOption('purchase_intent')],
            'request_category_id' => ['nullable', 'integer', 'exists:lead_categories,id'],
            'request_title' => ['nullable', 'string'],
        ] + $this->contactPhoneRules();
    }
}
