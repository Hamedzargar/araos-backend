<?php

use App\Support\LeadOptionDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_options', function (Blueprint $table) {
            $table->id();
            $table->string('type', 50);
            $table->string('key', 100);
            $table->string('label');
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->smallInteger('score')->nullable();
            $table->timestamps();

            $table->unique(['type', 'key']);
            $table->index(['type', 'is_active']);
        });

        Schema::table('input_sources', function (Blueprint $table) {
            $table->smallInteger('score')->nullable();
        });

        Schema::table('lead_categories', function (Blueprint $table) {
            $table->smallInteger('score')->nullable();
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->jsonb('other_values')->nullable();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->jsonb('other_values')->nullable();
        });

        $now = now();
        $rows = [];

        foreach (LeadOptionDefaults::options() as $type => $options) {
            foreach ($options as $option) {
                $rows[] = [
                    'type' => $type,
                    'key' => $option['key'],
                    'label' => $option['label'],
                    'is_active' => true,
                    'sort_order' => $option['sort_order'],
                    'score' => $option['score'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('lead_options')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('other_values');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn('other_values');
        });

        Schema::table('lead_categories', function (Blueprint $table) {
            $table->dropColumn('score');
        });

        Schema::table('input_sources', function (Blueprint $table) {
            $table->dropColumn('score');
        });

        Schema::dropIfExists('lead_options');
    }
};
