<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The `contract` context was never wired to any approval flow.
        // Soft-delete existing rows so historical records keep their id link.
        DB::table('rejection_reasons')
            ->where('context', 'contract')
            ->whereNull('deleted_at')
            ->update(['deleted_at' => now()]);
    }

    public function down(): void
    {
        DB::table('rejection_reasons')
            ->where('context', 'contract')
            ->update(['deleted_at' => null]);
    }
};
