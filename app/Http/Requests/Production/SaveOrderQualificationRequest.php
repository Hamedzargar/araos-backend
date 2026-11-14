<?php

namespace App\Http\Requests\Production;

use Illuminate\Foundation\Http\FormRequest;

class SaveOrderQualificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'answers' => ['required', 'array', 'min:1'],
            'answers.*.question_id' => [
                'required',
                'integer',
                'distinct',
                'exists:crm_qualification_questions,id',
            ],
            'answers.*.answer_text' => ['required', 'string'],
            'answers.*.score' => ['required', 'integer', 'min:1', 'max:10'],
        ];
    }
}
