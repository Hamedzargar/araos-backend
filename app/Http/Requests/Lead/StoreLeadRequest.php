<?php

namespace App\Http\Requests\Lead;

use App\Http\Requests\Lead\Concerns\ValidatesContactPhone;
use App\Models\InputSource;
use App\Rules\ValidLeadOption;
use App\Rules\ValidOtherValues;
use App\Support\IranianFormats;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeadRequest extends FormRequest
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
            // Organization info
            'trade_name' => ['required', 'string', 'max:255'],
            'organizational_unit' => ['required', new ValidLeadOption('organizational_unit')],
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:'.IranianFormats::PHONE],

            // Lead info
            'lead_type' => ['required', new ValidLeadOption('lead_type')],
            'interaction_type' => ['required', new ValidLeadOption('interaction_type')],
            'input_source_id' => ['required', 'integer', 'exists:input_sources,id'],
            'referrer_name' => ['nullable', 'string', 'max:255', Rule::requiredIf($requiresReferrer)],
            'referrer_phone' => ['nullable', 'string', 'regex:'.IranianFormats::MOBILE, Rule::requiredIf($requiresReferrer)],
            'other_channel_name' => ['nullable', 'string', 'max:255', Rule::requiredIf($requiresOther)],
            'other_values' => ['nullable', 'array', new ValidOtherValues],
            'note' => ['nullable', 'string'],
        ] + $this->contactPhoneRules();
    }
}
