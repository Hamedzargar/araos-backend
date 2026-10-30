<?php

namespace App\Enums;

enum ProductionBatchStatus: string
{
    case Queued = 'queued';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Stopped = 'stopped';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'در صف',
            self::InProgress => 'در حال انجام',
            self::Completed => 'تکمیل شده',
            self::Stopped => 'متوقف شده',
            self::Cancelled => 'لغو شده',
        };
    }
}
