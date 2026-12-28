<?php

namespace App\Actions\Production;

use App\Models\CrmQualificationQuestion;
use App\Models\Invoice;
use App\Support\HappyCallAccess;
use Illuminate\Validation\ValidationException;

class BuildOrderQualificationAction
{
    /**
     * @return array<string, mixed>
     */
    public function execute(Invoice $invoice): array
    {
        if (! $invoice->customerDelivery()->exists()) {
            throw ValidationException::withMessages([
                'invoice' => 'فقط سفارش‌های تحویل‌شده قابل ارزیابی هستند.',
            ]);
        }

        if (! HappyCallAccess::hasAssignedSpecialist($invoice)) {
            throw ValidationException::withMessages([
                'invoice' => 'تا زمانی که کارشناس CRM به سفارش تخصیص نیابد، ارزیابی امکان‌پذیر نیست.',
            ]);
        }

        // A completed order is frozen: return its snapshotted questions and
        // stored average, independent of the current question list.
        if ($invoice->qualification_completed_at !== null) {
            $answers = $invoice->qualificationAnswers()->orderBy('id')->get();

            return [
                'invoice_id' => $invoice->id,
                'pre_invoice_code' => $invoice->pre_invoice_code,
                'average' => $invoice->qualification_average !== null
                    ? (float) $invoice->qualification_average
                    : null,
                'completed' => true,
                'answered_count' => $answers->count(),
                'total_count' => $answers->count(),
                'questions' => $answers->map(fn ($answer) => [
                    'id' => $answer->crm_qualification_question_id,
                    'question' => $answer->question_text,
                    'description' => $answer->question_description,
                    'answer_text' => $answer->answer_text,
                    'score' => $answer->score,
                ])->values()->all(),
            ];
        }

        $questions = CrmQualificationQuestion::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $answers = $invoice->qualificationAnswers()
            ->get()
            ->keyBy('crm_qualification_question_id');

        $answered = $questions->filter(fn ($question) => $answers->has($question->id))->count();

        return [
            'invoice_id' => $invoice->id,
            'pre_invoice_code' => $invoice->pre_invoice_code,
            'average' => null,
            'completed' => false,
            'answered_count' => $answered,
            'total_count' => $questions->count(),
            'questions' => $questions->map(function ($question) use ($answers) {
                $answer = $answers->get($question->id);

                return [
                    'id' => $question->id,
                    'question' => $answer?->question_text ?? $question->question,
                    'description' => $answer?->question_description ?? $question->description,
                    'answer_text' => $answer?->answer_text,
                    'score' => $answer?->score,
                ];
            })->values()->all(),
        ];
    }
}
