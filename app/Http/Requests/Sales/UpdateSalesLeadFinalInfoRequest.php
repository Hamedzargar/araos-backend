<?php

namespace App\Http\Requests\Sales;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSalesLeadFinalInfoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'total_budget' => ['nullable', 'numeric', 'min:0'],
            'purchase_volume' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
