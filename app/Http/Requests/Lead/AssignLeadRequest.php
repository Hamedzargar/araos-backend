<?php

namespace App\Http\Requests\Lead;

use App\Enums\LeadStage;
use App\Models\Lead;
use App\Rules\LeadAssigneeEligible;
use App\Rules\SalesNegotiatorEligible;
use App\Support\LeadAccess;
use Illuminate\Foundation\Http\FormRequest;

class AssignLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $lead = $this->route('lead');

        return $lead instanceof Lead
            && LeadAccess::canAssign($this->user(), $lead);
    }

    public function rules(): array
    {
        $lead = $this->route('lead');
        $isSaleStage = $lead instanceof Lead
            && in_array($lead->stage?->value, LeadStage::saleStages(), true);

        return [
            'assigned_admin_id' => [
                'required',
                'integer',
                'exists:admins,id',
                $isSaleStage ? new SalesNegotiatorEligible : new LeadAssigneeEligible,
            ],
        ];
    }
}
