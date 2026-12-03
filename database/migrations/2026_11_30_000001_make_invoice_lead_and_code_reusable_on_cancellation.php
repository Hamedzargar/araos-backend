<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A pre-invoice cancelled before conversion frees its lead's one-time code.
     * The old invoice stays `cancelled` for audit, so the uniqueness of
     * `lead_id` / `pre_invoice_code` must only apply to active invoices.
     */
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE invoices DROP CONSTRAINT IF EXISTS invoices_lead_id_unique');
            DB::statement('ALTER TABLE invoices DROP CONSTRAINT IF EXISTS invoices_pre_invoice_code_unique');

            DB::statement("CREATE UNIQUE INDEX invoices_lead_id_active_unique ON invoices (lead_id) WHERE status <> 'cancelled'");
            DB::statement("CREATE UNIQUE INDEX invoices_pre_invoice_code_active_unique ON invoices (pre_invoice_code) WHERE status <> 'cancelled'");

            return;
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['lead_id']);
            $table->dropUnique(['pre_invoice_code']);
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS invoices_lead_id_active_unique');
            DB::statement('DROP INDEX IF EXISTS invoices_pre_invoice_code_active_unique');

            DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_lead_id_unique UNIQUE (lead_id)');
            DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_pre_invoice_code_unique UNIQUE (pre_invoice_code)');

            return;
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->unique('lead_id');
            $table->unique('pre_invoice_code');
        });
    }
};
