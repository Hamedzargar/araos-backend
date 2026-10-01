<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Inquiry workflow rework:
     * - supplier_quotes becomes one row per (variation, supplier): the quote is
     *   the supplier's current answer, not a history log.
     * - inquiries.status gains `pending` (a reopened step awaiting action).
     */
    public function up(): void
    {
        // Keep only the newest quote per (product, supplier) before enforcing it.
        DB::statement('
            DELETE FROM supplier_quotes a
            USING supplier_quotes b
            WHERE a.id < b.id
              AND a.product_id = b.product_id
              AND a.supplier_id = b.supplier_id
        ');

        Schema::table('supplier_quotes', function (Blueprint $table) {
            $table->unique(['product_id', 'supplier_id']);
        });

        $this->replaceStatusConstraint([
            'supplier_assignment',
            'pricing',
            'pending',
            'review',
            'approved',
            'rejected',
            'cancelled',
            'expired',
        ]);
    }

    public function down(): void
    {
        // `pending` has no equivalent in the old constraint; fold it into review.
        DB::table('inquiries')->where('status', 'pending')->update(['status' => 'review']);

        $this->replaceStatusConstraint([
            'supplier_assignment',
            'pricing',
            'review',
            'approved',
            'rejected',
            'cancelled',
            'expired',
        ]);

        Schema::table('supplier_quotes', function (Blueprint $table) {
            $table->dropUnique(['product_id', 'supplier_id']);
        });
    }

    /**
     * @param  array<int, string>  $values
     */
    protected function replaceStatusConstraint(array $values): void
    {
        $constraint = DB::selectOne("
            SELECT con.conname
            FROM pg_constraint con
            JOIN pg_class rel ON rel.oid = con.conrelid
            JOIN pg_attribute att ON att.attrelid = rel.oid AND att.attnum = ANY (con.conkey)
            WHERE rel.relname = 'inquiries'
              AND att.attname = 'status'
              AND con.contype = 'c'
        ");

        if ($constraint) {
            DB::statement('ALTER TABLE inquiries DROP CONSTRAINT "'.$constraint->conname.'"');
        }

        $allowed = collect($values)
            ->map(fn (string $value) => "'".$value."'")
            ->implode(', ');

        DB::statement("ALTER TABLE inquiries ADD CONSTRAINT inquiries_status_check CHECK (status IN ({$allowed}))");
    }
};
