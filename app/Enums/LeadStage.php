<?php

namespace App\Enums;

enum LeadStage: string
{
    case Lead = 'lead';
    case Funnel11 = 'funnel_1_1';
    case Funnel21 = 'funnel_2_1';
    case Funnel22 = 'funnel_2_2';
    case Funnel31 = 'funnel_3_1';
    case Funnel32 = 'funnel_3_2';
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
            self::Funnel11 => 'قیف ۱-۱',
            self::Funnel21 => 'قیف ۲-۱',
            self::Funnel22 => 'قیف ۲-۲',
            self::Funnel31 => 'قیف ۳-۱',
            self::Funnel32 => 'قیف ۳-۲',
            self::Funnel4 => 'قیف ۴',
            self::Funnel5 => 'قیف ۵',
            self::Invoiced => 'فاکتور شده',
            self::ColdPool => 'استخر سرد',
            self::DeathPool => 'استخر مرگ',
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
            self::Funnel31 => 45,
            self::Funnel32 => 55,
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
            self::Funnel22 => self::Funnel31,
            self::Funnel31 => self::Funnel32,
            self::Funnel32 => self::Funnel4,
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
            self::Funnel31->value,
            self::Funnel32->value,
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
            self::Funnel31->value,
            self::Funnel32->value,
            self::Funnel4->value,
            self::Funnel5->value,
        ];
    }
}
