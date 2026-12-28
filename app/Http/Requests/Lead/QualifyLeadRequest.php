<?php

namespace App\Http\Requests\Lead;

use App\Enums\LeadPool;
use App\Rules\SalesNegotiatorEligible;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QualifyLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['assign_specialist', 'team_lead', 'random_pool', 'crm_cartable'])],
            'pool' => ['required_unless:action,crm_cartable', 'nullable', Rule::enum(LeadPool::class)],
            'existing_customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'team_lead_id' => ['nullable', 'required_if:action,team_lead', 'integer', 'exists:admins,id'],
            'negotiator_id' => ['nullable', 'integer', 'exists:admins,id', new SalesNegotiatorEligible],
        ];
    }
}
