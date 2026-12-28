<?php

namespace App\Http\Requests\Lead;

use App\Http\Requests\Lead\Concerns\ValidatesContactPhone;
use App\Rules\ValidLeadOption;
use App\Rules\ValidOtherValues;
use App\Support\IranianFormats;
use Illuminate\Foundation\Http\FormRequest;

class SendColdLeadToEvaluationRequest extends FormRequest
{
    use ValidatesContactPhone;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // sady: تمام فیلدهای فرم ثبت لید برای ویرایش در مودال ارسال به ارزیاب
            'trade_name' => ['nullable', 'string', 'max:255'],
            'full_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:'.IranianFormats::PHONE],
            'organizational_unit' => ['nullable', new ValidLeadOption('organizational_unit')],
            'organizational_position' => ['nullable', new ValidLeadOption('organizational_position')],
            'lead_type' => ['nullable', new ValidLeadOption('lead_type')],
            'interaction_type' => ['nullable', new ValidLeadOption('interaction_type')],
            'input_source_id' => ['nullable', 'integer', 'exists:input_sources,id'],
            'referrer_name' => ['nullable', 'string', 'max:255'],
            'referrer_phone' => ['nullable', 'string', 'regex:'.IranianFormats::MOBILE],
            'other_channel_name' => ['nullable', 'string', 'max:255'],
            'other_values' => ['nullable', 'array', new ValidOtherValues],
            // sady: یادداشت اجباری هنگام ارسال به ارزیاب
            'notes' => ['required', 'string', 'min:1', 'max:2000'],
        ] + $this->contactPhoneRules();
    }
}
