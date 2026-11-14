<?php

namespace App\Http\Requests\Production;

use App\Enums\ProductionLine;
use App\Enums\ProductionShift;
use App\Rules\JalaliDate as JalaliDateRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductionMonitoringRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => ['nullable', new JalaliDateRule],
            'shift' => ['nullable', Rule::enum(ProductionShift::class)],
            'production_line' => ['nullable', Rule::enum(ProductionLine::class)],
            'slot_id' => ['nullable', 'integer', 'exists:production_slots,id'],
        ];
    }
}
