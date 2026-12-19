<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DigitCleanup
{
    /**
     * Normalize Persian/Arabic/fullwidth digits in the configured string and
     * JSON columns.
     *
     * @return array{rows: int, columns: int}
     */
    public static function run(bool $dryRun = false): array
    {
        $rows = 0;
        $columns = 0;

        foreach (config('digit_normalization.columns', []) as $table => $tableColumns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            DB::table($table)->orderBy('id')->chunkById(500, function ($records) use ($table, $tableColumns, $dryRun, &$rows, &$columns) {
                foreach ($records as $record) {
                    $updates = [];

                    foreach ($tableColumns as $column) {
                        $value = $record->{$column} ?? null;

                        if (! is_string($value)) {
                            continue;
                        }

                        $normalized = DigitNormalizer::normalize($value);

                        if ($normalized !== $value) {
                            $updates[$column] = $normalized;
                        }
                    }

                    if ($updates === []) {
                        continue;
                    }

                    $rows++;
                    $columns += count($updates);

                    if (! $dryRun) {
                        DB::table($table)->where('id', $record->id)->update($updates);
                    }
                }
            });
        }

        foreach (config('digit_normalization.json_columns', []) as $table => $tableColumns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            DB::table($table)->orderBy('id')->chunkById(500, function ($records) use ($table, $tableColumns, $dryRun, &$rows, &$columns) {
                foreach ($records as $record) {
                    $updates = [];

                    foreach ($tableColumns as $column => $keys) {
                        $json = $record->{$column} ?? null;

                        if (! is_string($json)) {
                            continue;
                        }

                        $data = json_decode($json, true);

                        if (! is_array($data)) {
                            continue;
                        }

                        $changed = false;

                        foreach ($keys as $key) {
                            if (isset($data[$key]) && is_string($data[$key])) {
                                $normalized = DigitNormalizer::normalize($data[$key]);

                                if ($normalized !== $data[$key]) {
                                    $data[$key] = $normalized;
                                    $changed = true;
                                }
                            }
                        }

                        if ($changed) {
                            $updates[$column] = json_encode($data, JSON_UNESCAPED_UNICODE);
                        }
                    }

                    if ($updates === []) {
                        continue;
                    }

                    $rows++;
                    $columns += count($updates);

                    if (! $dryRun) {
                        DB::table($table)->where('id', $record->id)->update($updates);
                    }
                }
            });
        }

        return ['rows' => $rows, 'columns' => $columns];
    }
}
