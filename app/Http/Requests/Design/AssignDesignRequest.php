<?php

namespace App\Http\Requests\Design;

use App\Rules\DesignAdminEligible;
use Illuminate\Foundation\Http\FormRequest;

class AssignDesignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'assigned_admin_id' => [
                'nullable',
                'integer',
                'exists:admins,id',
                new DesignAdminEligible,
            ],
        ];
    }
}
