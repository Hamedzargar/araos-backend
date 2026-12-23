<?php

namespace Database\Seeders;

use App\Models\CrmQualificationQuestion;
use Illuminate\Database\Seeder;

class CrmQualificationQuestionSeeder extends Seeder
{
    public function run(): void
    {
        $questions = [
            ['question' => 'چه محصولی مورد نظر شماست؟', 'description' => 'شرح مختصر محصول درخواستی'],
            ['question' => 'حجم تقریبی سفارش چقدر است؟', 'description' => 'تعداد محصول یا واحد'],
            ['question' => 'زمان نیاز به سفارش چه زمانی است؟', 'description' => null],
        ];

        foreach ($questions as $question) {
            CrmQualificationQuestion::firstOrCreate(
                ['question' => $question['question']],
                ['description' => $question['description'], 'is_active' => true]
            );
        }
    }
}
