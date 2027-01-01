<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'inquiries',
            'data_entry_requests',
            'supply_orders',
            'invoice_cancellation_requests',
        ] as $tableName) {
            if (! Schema::hasColumn($tableName, 'cancellation_notes')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->text('cancellation_notes')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach ([
            'inquiries',
            'data_entry_requests',
            'supply_orders',
            'invoice_cancellation_requests',
        ] as $tableName) {
            if (Schema::hasColumn($tableName, 'cancellation_notes')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('cancellation_notes');
                });
            }
        }
    }
};
