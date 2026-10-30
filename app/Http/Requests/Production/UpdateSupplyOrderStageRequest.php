<?php

namespace App\Http\Requests\Production;

use App\Enums\SupplyOrderStageStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupplyOrderStageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(SupplyOrderStageStatus::class)],
            'notes' => ['nullable', 'string'],
        ];
    }
}
