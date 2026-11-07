<?php

namespace App\Http\Requests\Production;

use App\Enums\ProductionScrapType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportProductionScrapsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.type' => ['nullable', Rule::enum(ProductionScrapType::class)],
            'items.*.reason' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
