<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('invoices', 'organization_unit')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->string('organization_unit')->nullable();
            });
        }

        DB::table('invoices')
            ->whereNull('organization_unit')
            ->update([
                'organization_unit' => DB::raw(
                    'COALESCE('.
                    '(SELECT cu.organizational_unit FROM customer_user cu WHERE cu.id = invoices.customer_user_id), '.
                    '(SELECT cu2.organizational_unit FROM leads l JOIN customer_user cu2 ON cu2.id = l.customer_user_id WHERE l.id = invoices.lead_id)'.
                    ')'
                ),
            ]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('invoices', 'organization_unit')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropColumn('organization_unit');
            });
        }
    }
};
