<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Slug uniqueness must ignore soft-deleted rows so a deleted record
     * releases its slug (Slug::unique() filters on deleted_at IS NULL).
     * Postgres makes this possible with a partial unique index.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_slug_unique');
        DB::statement('CREATE UNIQUE INDEX products_slug_unique ON products (slug) WHERE deleted_at IS NULL');

        DB::statement('ALTER TABLE bundles DROP CONSTRAINT IF EXISTS bundles_slug_unique');
        DB::statement('CREATE UNIQUE INDEX bundles_slug_unique ON bundles (slug) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        $this->deduplicate('products');
        DB::statement('DROP INDEX IF EXISTS products_slug_unique');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_slug_unique UNIQUE (slug)');

        $this->deduplicate('bundles');
        DB::statement('DROP INDEX IF EXISTS bundles_slug_unique');
        DB::statement('ALTER TABLE bundles ADD CONSTRAINT bundles_slug_unique UNIQUE (slug)');
    }

    /**
     * Rename soft-deleted rows that would clash once the partial index is
     * replaced by a global unique constraint (a plain constraint covers
     * trashed rows too, which the app intentionally allowed to collide).
     */
    private function deduplicate(string $table): void
    {
        DB::statement(<<<SQL
            UPDATE {$table} target
            SET slug = target.slug || '-deleted-' || target.id
            WHERE target.deleted_at IS NOT NULL
              AND EXISTS (
                  SELECT 1 FROM {$table} other
                  WHERE other.slug = target.slug
                    AND other.id <> target.id
              )
        SQL);
    }
};
