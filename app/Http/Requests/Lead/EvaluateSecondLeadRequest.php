<?php

namespace App\Http\Requests\Lead;

use App\Rules\LeadAssigneeEligible;
use App\Rules\SalesNegotiatorEligible;
use Illuminate\Foundation\Http\FormRequest;

class EvaluateSecondLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'prospector_id' => ['required', 'integer', 'exists:admins,id', new LeadAssigneeEligible],
            'negotiator_id' => ['required', 'integer', 'exists:admins,id', new SalesNegotiatorEligible],
        ];
    }
}
