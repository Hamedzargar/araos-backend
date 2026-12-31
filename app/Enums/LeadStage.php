<?php

namespace App\Enums;

enum LeadStage: string
{
    case Lead = 'lead';
    case Funnel11 = 'funnel_1_1';
    case Funnel21 = 'funnel_2_1';
    case Funnel22 = 'funnel_2_2';
    case Funnel3 = 'funnel_3';
    case Funnel4 = 'funnel_4';
    case Funnel5 = 'funnel_5';
    case Invoiced = 'invoiced';
    case ColdPool = 'cold_pool';
    case DeathPool = 'death_pool';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Lead => 'لید',
            self::Funnel11 => 'Funnel 1',
            self::Funnel21 => 'قیف ۲-۱',
            self::Funnel22 => 'قیف ۲-۲',
            self::Funnel3 => 'قیف ۳',
            self::Funnel4 => 'پیش‌فاکتور',
            self::Funnel5 => 'پیش‌فاکتور رسمی',
            self::Invoiced => 'فاکتور رسمی',
            self::ColdPool => 'استخر سرد',
            self::DeathPool => 'استخر خاموش',
            self::Cancelled => 'لغو شده',
        };
    }

    /**
     * Completion percentage used for Lead.completion_percent.
     */
    public function completionPercent(): int
    {
        return match ($this) {
            self::Lead => 0,
            self::Funnel11 => 10,
            self::Funnel21 => 20,
            self::Funnel22 => 30,
            self::Funnel3 => 50,
            self::Funnel4 => 75,
            self::Funnel5 => 90,
            self::Invoiced => 100,
            self::ColdPool, self::DeathPool, self::Cancelled => 0,
        };
    }

    /**
     * The next stage in the linear pipeline, or null for terminal stages.
     */
    public function next(): ?self
    {
        return match ($this) {
            self::Lead => self::Funnel11,
            self::Funnel11 => self::Funnel21,
            self::Funnel21 => self::Funnel22,
            self::Funnel22 => self::Funnel3,
            self::Funnel3 => self::Funnel4,
            self::Funnel4 => self::Funnel5,
            self::Funnel5 => self::Invoiced,
            self::Invoiced, self::ColdPool, self::DeathPool, self::Cancelled => null,
        };
    }

    /**
     * Stages owned by the marketing department.
     *
     * @return array<int, string>
     */
    public static function marketingStages(): array
    {
        return [
            self::Lead->value,
            self::Funnel11->value,
            self::Funnel21->value,
            self::Funnel22->value,
        ];
    }

    /**
     * Stages owned by the sales department.
     *
     * @return array<int, string>
     */
    public static function saleStages(): array
    {
        return [
            self::Funnel3->value,
            self::Funnel4->value,
            self::Funnel5->value,
            self::Invoiced->value,
        ];
    }

    /**
     * Active (non-terminal) stages that can carry an assignment.
     *
     * @return array<int, string>
     */
    public static function slaStages(): array
    {
        return [
            self::Lead->value,
            self::Funnel11->value,
            self::Funnel21->value,
            self::Funnel22->value,
            self::Funnel3->value,
            self::Funnel4->value,
            self::Funnel5->value,
        ];
    }
}
