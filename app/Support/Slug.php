<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class Slug
{
    /**
     * Ensure a slug is unique within a table column, appending a numeric
     * suffix (e.g. `foo-2`, `foo-3`) when the base slug is already taken.
     *
     * @param  string  $slug      base slug (already slugified)
     * @param  string  $table     table to check uniqueness against
     * @param  string  $column    unique column (default `slug`)
     * @param  ?int    $ignoreId  row id to exclude (for updates)
     */
    public static function unique(string $slug, string $table, string $column = 'slug', ?int $ignoreId = null): string
    {
        $taken = fn (string $candidate) => DB::table($table)
            ->where($column, $candidate)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if (! $taken($slug)) {
            return $slug;
        }

        $suffix = 2;

        while ($taken($slug.'-'.$suffix)) {
            $suffix++;
        }

        return $slug.'-'.$suffix;
    }
}