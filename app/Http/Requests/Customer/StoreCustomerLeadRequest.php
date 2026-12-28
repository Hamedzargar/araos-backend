<?php

namespace App\Http\Requests\Customer;

use App\Http\Requests\Lead\Concerns\ValidatesContactPhone;
use App\Rules\ValidLeadOption;
use App\Rules\ValidOtherValues;
use App\Support\IranianFormats;
use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerLeadRequest extends FormRequest
{
    use ValidatesContactPhone;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'organizational_unit' => ['required', new ValidLeadOption('organizational_unit')],
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:'.IranianFormats::PHONE],
            'lead_type' => ['required', new ValidLeadOption('lead_type')],
            'interaction_type' => ['required', new ValidLeadOption('interaction_type')],
            'input_source_id' => ['required', 'integer', 'exists:input_sources,id'],
            'request_title' => ['nullable', 'string'],
            'referrer_name' => ['nullable', 'string', 'max:255'],
            'referrer_phone' => ['nullable', 'string', 'regex:'.IranianFormats::MOBILE],
            'other_channel_name' => ['nullable', 'string', 'max:255'],
            'other_values' => ['nullable', 'array', new ValidOtherValues],
        ] + $this->contactPhoneRules();
    }
}
