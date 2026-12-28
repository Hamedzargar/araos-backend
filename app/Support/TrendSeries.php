<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Zero-filled date-bucketed aggregate series (UTC) for dashboard charts.
 */
class TrendSeries
{
    public const BUCKETS = ['day', 'week', 'month'];

    /**
     * Resolve `from` / `to` / `bucket` defaults from validated query data.
     * Defaults: bucket = day, to = today (UTC), from = to - 29 days.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: string, 2: string} [from, to, bucket]
     */
    public static function range(array $data): array
    {
        $bucket = $data['bucket'] ?? 'day';
        $to = isset($data['to'])
            ? CarbonImmutable::parse($data['to'], 'UTC')->startOfDay()
            : CarbonImmutable::now('UTC')->startOfDay();
        $from = isset($data['from'])
            ? CarbonImmutable::parse($data['from'], 'UTC')->startOfDay()
            : $to->subDays(29);

        if ($from->gt($to)) {
            throw ValidationException::withMessages([
                'to' => 'The to date must be a date after or equal to from.',
            ]);
        }

        return [$from->toDateString(), $to->toDateString(), $bucket];
    }

    /**
     * Count rows per bucket on `$dateColumn`, zero-filling missing buckets.
     * The range is aligned outward to the bucket boundary for week (Mon–Sun)
     * and month, and the aligned range is returned.
     *
     * @return array{from: string, to: string, bucket: string, series: array<int, array{bucket: string, total: int}>, total: int}
     */
    public static function build(Builder $query, string $dateColumn, string $from, string $to, string $bucket): array
    {
        if (! in_array($bucket, self::BUCKETS, true)) {
            throw ValidationException::withMessages([
                'bucket' => 'The selected bucket is invalid.',
            ]);
        }

        $start = CarbonImmutable::parse($from, 'UTC')->startOfDay();
        $end = CarbonImmutable::parse($to, 'UTC')->endOfDay();

        if ($bucket === 'week') {
            $start = $start->startOfWeek(CarbonImmutable::MONDAY);
            $end = $end->endOfWeek(CarbonImmutable::SUNDAY);
        } elseif ($bucket === 'month') {
            $start = $start->startOfMonth();
            $end = $end->endOfMonth();
        }

        $trunc = "date_trunc('{$bucket}', {$dateColumn})::date";

        $rows = (clone $query)
            ->whereBetween($dateColumn, [$start, $end])
            ->selectRaw("{$trunc} as trend_bucket, COUNT(*) as total")
            ->groupByRaw($trunc)
            ->pluck('total', 'trend_bucket');

        $series = [];
        $total = 0;

        for ($cursor = $start; $cursor->lte($end); $cursor = match ($bucket) {
            'day' => $cursor->addDay(),
            'week' => $cursor->addWeek(),
            'month' => $cursor->addMonthNoOverflow(),
        }) {
            $label = $cursor->toDateString();
            $count = (int) ($rows[$label] ?? 0);
            $series[] = ['bucket' => $label, 'total' => $count];
            $total += $count;
        }

        return [
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'bucket' => $bucket,
            'series' => $series,
            'total' => $total,
        ];
    }
}
