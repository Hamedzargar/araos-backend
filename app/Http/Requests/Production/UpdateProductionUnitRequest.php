<?php

namespace App\Http\Requests\Production;

use App\Enums\ProductionUnitStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductionUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(ProductionUnitStatus::class)],
            'scrap_reason' => ['nullable', 'string'],
        ];
    }
}
