<?php

namespace App\Http\Requests\Production;

use App\Enums\ProductionLine;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignProductionLineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'production_line' => ['required', Rule::enum(ProductionLine::class)],
        ];
    }
}
