<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Extend the default notifications table:
     * - data stored as jsonb
     * - seen_at (bell opened) distinct from read_at (clicked)
     * - composite + partial indexes for the user panel queries
     */
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->timestamp('seen_at')->nullable()->after('read_at');
            $table->index(['notifiable_type', 'notifiable_id', 'created_at'], 'notifications_notifiable_created_idx');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE notifications ALTER COLUMN data TYPE jsonb USING data::jsonb');
        } else {
            Schema::table('notifications', function (Blueprint $table) {
                $table->jsonb('data')->change();
            });
        }

        DB::statement('CREATE INDEX notifications_unread_partial ON notifications (notifiable_id) WHERE read_at IS NULL');
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex('notifications_notifiable_created_idx');
            $table->dropColumn('seen_at');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE notifications ALTER COLUMN data TYPE text USING data::text');
        } else {
            Schema::table('notifications', function (Blueprint $table) {
                $table->text('data')->change();
            });
        }

        DB::statement('DROP INDEX IF EXISTS notifications_unread_partial');
    }
};
