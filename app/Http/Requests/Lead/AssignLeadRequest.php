<?php

namespace App\Http\Requests\Lead;

use App\Rules\LeadAssigneeEligible;
use Illuminate\Foundation\Http\FormRequest;

class AssignLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'assigned_admin_id' => [
                'required',
                'integer',
                'exists:admins,id',
                new LeadAssigneeEligible,
            ],
        ];
    }
}
