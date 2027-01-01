<?php

namespace App\Models;

use App\Support\Price;
use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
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
        'warning_percent' => 'integer',
    ];

    /**
     * sady: ساعت مهلت SLA می‌تواند اعشاری باشد (مثلاً 0.1 یا 0.01 ساعت برای تست)؛
     * مقادیر صحیح مثل قبل به‌صورت عدد صحیح برگردانده می‌شوند.
     */
    protected function deadlineHours(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => Price::format($value),
        );
    }

    /**
     * sady: ساعت مهلت SLA برای یک مرحله؛ null یعنی این مرحله SLA ندارد.
     */
    public static function hoursFor(?string $stage): int|float|null
    {
        if ($stage === null || in_array($stage, self::EXCLUDED_KEYS, true)) {
            return null;
        }

        // sady: نگاشت کلیدهای قدیمی Funnel 3 به کلید واحد funnel_3
        if (in_array($stage, ['funnel_3_1', 'funnel_3_2'], true)) {
            $stage = 'funnel_3';
        }

        $hours = static::query()->where('key', $stage)->value('deadline_hours');

        return $hours !== null ? Price::format($hours) : null;
    }
}
