<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->timestamp('pre_invoice_created_at')->nullable();
        });

        // Real dates instead of free-form (Jalali) strings so they can be
        // compared / ordered / validated. Existing data is intentionally dropped.
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn('customer_site_suggested_date');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->date('customer_site_suggested_date')->nullable();
        });

        Schema::table('lead_bundles', function (Blueprint $table) {
            $table->dropColumn('bundle_needed_date');
        });

        Schema::table('lead_bundles', function (Blueprint $table) {
            $table->date('bundle_needed_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn('pre_invoice_created_at');
            $table->dropColumn('customer_site_suggested_date');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->string('customer_site_suggested_date')->nullable();
        });

        Schema::table('lead_bundles', function (Blueprint $table) {
            $table->dropColumn('bundle_needed_date');
        });

        Schema::table('lead_bundles', function (Blueprint $table) {
            $table->string('bundle_needed_date')->nullable();
        });
    }
};
