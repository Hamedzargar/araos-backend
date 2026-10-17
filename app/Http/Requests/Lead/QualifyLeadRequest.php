<?php

namespace App\Http\Requests\Lead;

use App\Enums\LeadPool;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QualifyLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'pool' => ['required', Rule::enum(LeadPool::class)],
        ];
    }
}
