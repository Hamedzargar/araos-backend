<?php

namespace App\Http\Requests\Approval;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideApprovalRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'decisions' => ['required', 'array', 'min:1'],
            'decisions.*.step_id' => ['required', 'integer'],
            'decisions.*.action' => ['required', Rule::in(['approve', 'reject'])],
            'decisions.*.rejection_reason_id' => ['nullable', 'integer', 'exists:rejection_reasons,id'],
            'decisions.*.rejection_notes' => ['nullable', 'string', 'max:1000'],
            'assigned_admin_id' => ['nullable', 'integer', 'exists:admins,id'],
        ];
    }
}
