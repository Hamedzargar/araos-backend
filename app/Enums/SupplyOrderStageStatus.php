<?php

namespace App\Enums;

enum SupplyOrderStageStatus: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار',
            self::InProgress => 'در حال انجام',
            self::Done => 'انجام شده',
            self::Rejected => 'رد شده',
        };
    }
}
