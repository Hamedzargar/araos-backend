<?php

namespace App\Models;

use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'key', 'deadline_hours', 'warning_percent'])]
class CrmSlaStage extends Model
{
    use HasAuditLog;

    /**
     * sady: مراحلی که چرخه زمانی/SLA ندارند و نباید تایمر داشته باشند.
     */
    public const EXCLUDED_KEYS = [
        // sady: مرحله lead (در انتظار ارزیابی) تایمر/SLA ندارد
        'lead',
        'cold_pool',
        'death_pool',
        'cancelled',
        'invoiced',
        'funnel_5',
    ];

    protected $casts = [
        'deadline_hours' => 'integer',
        'warning_percent' => 'integer',
    ];

    /**
     * sady: ساعت مهلت SLA برای یک مرحله؛ null یعنی این مرحله SLA ندارد.
     */
    public static function hoursFor(?string $stage): ?int
    {
        if ($stage === null || in_array($stage, self::EXCLUDED_KEYS, true)) {
            return null;
        }

        // sady: نگاشت کلیدهای قدیمی Funnel 3 به کلید واحد funnel_3
        if (in_array($stage, ['funnel_3_1', 'funnel_3_2'], true)) {
            $stage = 'funnel_3';
        }

        $hours = static::query()->where('key', $stage)->value('deadline_hours');

        return $hours !== null ? (int) $hours : null;
    }
}
