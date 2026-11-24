<?php

namespace App\Enums;

enum DesignProjectStatus: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار',
            self::InProgress => 'در حال انجام',
            self::Completed => 'تکمیل شده',
            self::Cancelled => 'لغو شده',
        };
    }
}
