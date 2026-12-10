<?php

namespace App\Http\Requests\Lead;

use App\Enums\InteractionType;
use App\Enums\LeadType;
use App\Enums\OrganizationalUnit;
use App\Http\Requests\Lead\Concerns\ValidatesContactPhone;
use App\Models\InputSource;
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
            'organizational_unit' => ['required', Rule::enum(OrganizationalUnit::class)],
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],

            // Lead info
            'lead_type' => ['required', Rule::enum(LeadType::class)],
            'interaction_type' => ['required', Rule::enum(InteractionType::class)],
            'input_source_id' => ['required', 'integer', 'exists:input_sources,id'],
            'referrer_name' => ['nullable', 'string', 'max:255', Rule::requiredIf($requiresReferrer)],
            'referrer_phone' => ['nullable', 'string', 'max:30', Rule::requiredIf($requiresReferrer)],
            'other_channel_name' => ['nullable', 'string', 'max:255', Rule::requiredIf($requiresOther)],
            'note' => ['nullable', 'string'],
        ] + $this->contactPhoneRules();
    }
}
