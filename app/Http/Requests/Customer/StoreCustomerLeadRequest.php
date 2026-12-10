<?php

namespace App\Http\Requests\Customer;

use App\Enums\InteractionType;
use App\Enums\LeadType;
use App\Enums\OrganizationalUnit;
use App\Http\Requests\Lead\Concerns\ValidatesContactPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'organizational_unit' => ['required', Rule::enum(OrganizationalUnit::class)],
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'lead_type' => ['required', Rule::enum(LeadType::class)],
            'interaction_type' => ['required', Rule::enum(InteractionType::class)],
            'input_source_id' => ['required', 'integer', 'exists:input_sources,id'],
            'request_title' => ['nullable', 'string'],
            'referrer_name' => ['nullable', 'string', 'max:255'],
            'referrer_phone' => ['nullable', 'string', 'max:30'],
            'other_channel_name' => ['nullable', 'string', 'max:255'],
        ] + $this->contactPhoneRules();
    }
}
