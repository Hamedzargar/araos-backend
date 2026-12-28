<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rejection_reasons', function (Blueprint $table) {
            $table->integer('sort_order')->default(0)->after('is_active');
            $table->softDeletes();
        });

        // Preserve the previous `orderBy('id')` ordering as the initial sort order.
        DB::table('rejection_reasons')->update(['sort_order' => DB::raw('id')]);

        Schema::table('invoice_item_components', function (Blueprint $table) {
            $table->string('rejection_reason_title')->nullable()->after('rejection_reason_id');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->string('not_interested_reason_title')->nullable()->after('not_interested_reason_id');
        });

        // Backfill title snapshots for existing rows.
        DB::statement(
            'UPDATE invoice_item_components
             SET rejection_reason_title = (
                 SELECT title FROM rejection_reasons WHERE rejection_reasons.id = invoice_item_components.rejection_reason_id
             )
             WHERE rejection_reason_id IS NOT NULL'
        );

        DB::statement(
            'UPDATE leads
             SET not_interested_reason_title = (
                 SELECT title FROM rejection_reasons WHERE rejection_reasons.id = leads.not_interested_reason_id
             )
             WHERE not_interested_reason_id IS NOT NULL'
        );
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn('not_interested_reason_title');
        });

        Schema::table('invoice_item_components', function (Blueprint $table) {
            $table->dropColumn('rejection_reason_title');
        });

        Schema::table('rejection_reasons', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn('sort_order');
        });
    }
};
