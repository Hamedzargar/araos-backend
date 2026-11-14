<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_qualification_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('crm_qualification_question_id')
                ->nullable()
                ->constrained('crm_qualification_questions')
                ->nullOnDelete();
            $table->string('question_text');
            $table->text('question_description')->nullable();
            $table->text('answer_text');
            $table->unsignedTinyInteger('score');
            $table->timestamps();

            $table->unique(['invoice_id', 'crm_qualification_question_id'], 'invoice_question_unique');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('qualification_average', 3, 1)->nullable()->after('discount_amount');
            $table->timestamp('qualification_completed_at')->nullable()->after('qualification_average');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['qualification_average', 'qualification_completed_at']);
        });

        Schema::dropIfExists('invoice_qualification_answers');
    }
};
