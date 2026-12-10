<?php

namespace App\Enums;

enum SalesMeetingStatus: string
{
    case Scheduled = 'scheduled';
    case Completed = 'completed';
    case CustomerNoShow = 'customer_no_show';
    case ExpertNoShow = 'expert_no_show';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'زمان‌بندی شده',
            self::Completed => 'انجام شده',
            self::CustomerNoShow => 'عدم حضور مشتری',
            self::ExpertNoShow => 'عدم حضور کارشناس',
            self::Cancelled => 'لغو شده',
        };
    }

    /**
     * The next step in the meeting lifecycle, or null for terminal statuses.
     */
    public function next(): ?self
    {
        return match ($this) {
            self::Scheduled => self::Completed,
            self::Completed, self::CustomerNoShow, self::ExpertNoShow, self::Cancelled => null,
        };
    }
}
