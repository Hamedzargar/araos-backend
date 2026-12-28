<?php

namespace App\Http\Requests\Production;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DelaySupplyOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason_id' => [
                'required',
                'integer',
                Rule::exists('rejection_reasons', 'id')->where('context', 'supply_order')->whereNull('deleted_at'),
            ],
            'description' => ['nullable', 'string'],
            'announced_date' => ['required', 'string'],
        ];
    }
}
