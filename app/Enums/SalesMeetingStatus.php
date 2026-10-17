<?php

namespace App\Enums;

enum SalesMeetingStatus: string
{
    case PendingDecision = 'pending_decision';
    case PreInvoice = 'pre_invoice';
    case Completed = 'completed';
    case CustomerNoShow = 'customer_no_show';
    case ExpertNoShow = 'expert_no_show';

    public function label(): string
    {
        return match ($this) {
            self::PendingDecision => 'در انتظار تصمیم',
            self::PreInvoice => 'پیش‌فاکتور',
            self::Completed => 'انجام شده',
            self::CustomerNoShow => 'عدم حضور مشتری',
            self::ExpertNoShow => 'عدم حضور کارشناس',
        };
    }

    /**
     * The next step in the meeting lifecycle, or null for terminal/off-track
     * statuses (Completed and the no-show outcomes).
     */
    public function next(): ?self
    {
        return match ($this) {
            self::PendingDecision => self::PreInvoice,
            self::PreInvoice => self::Completed,
            self::Completed, self::CustomerNoShow, self::ExpertNoShow => null,
        };
    }
}
