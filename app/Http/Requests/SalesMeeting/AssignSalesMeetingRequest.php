<?php

namespace App\Http\Requests\SalesMeeting;

use App\Rules\SalesNegotiatorEligible;
use Illuminate\Foundation\Http\FormRequest;

class AssignSalesMeetingRequest extends FormRequest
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
                new SalesNegotiatorEligible,
            ],
        ];
    }
}
