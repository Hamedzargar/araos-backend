<?php

namespace App\Http\Requests\Production;

use App\Enums\ProductionScrapType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportProductionScrapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'type' => ['required', Rule::enum(ProductionScrapType::class)],
            'reason' => ['nullable', 'string'],
        ];
    }
}
