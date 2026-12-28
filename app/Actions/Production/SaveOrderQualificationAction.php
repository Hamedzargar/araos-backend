<?php

namespace App\Actions\Production;

use App\Models\CrmQualificationQuestion;
use App\Models\Invoice;
use App\Support\HappyCallAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves order-scoped qualification answers. Only delivered orders can be
 * evaluated. The question text is snapshotted on each answer. When every active
 * question is answered, the overall average is calculated once and the order is
 * frozen; later question edits/additions/deletions do not affect it.
 */
class SaveOrderQualificationAction
{
    /**
     * @param  array<int, array<string, mixed>>  $answers
     * @return array<string, mixed>
     */
    public function execute(Invoice $invoice, array $answers, ?int $adminId = null): array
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

        if ($invoice->qualification_completed_at !== null) {
            return (new BuildOrderQualificationAction)->execute($invoice);
        }

        $questions = CrmQualificationQuestion::query()
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        if ($questions->isEmpty()) {
            throw ValidationException::withMessages([
                'answers' => 'سوال فعالی برای ارزیابی وجود ندارد.',
            ]);
        }

        DB::transaction(function () use ($invoice, $answers, $questions) {
            foreach ($answers as $row) {
                $question = $questions->get((int) $row['question_id']);

                if (! $question) {
                    continue;
                }

                $invoice->qualificationAnswers()->updateOrCreate(
                    ['crm_qualification_question_id' => $question->id],
                    [
                        'question_text' => $question->question,
                        'question_description' => $question->description,
                        'answer_text' => $row['answer_text'],
                        'score' => (int) $row['score'],
                    ],
                );
            }

            $answered = $invoice->qualificationAnswers()
                ->whereIn('crm_qualification_question_id', $questions->keys())
                ->get();

            if ($answered->count() >= $questions->count()) {
                $invoice->update([
                    'qualification_average' => round((float) $answered->avg('score'), 1),
                    'qualification_completed_at' => now(),
                ]);
            }
        });

        return (new BuildOrderQualificationAction)->execute($invoice->fresh());
    }
}
