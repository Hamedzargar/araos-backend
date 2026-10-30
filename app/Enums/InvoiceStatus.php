<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case PreInvoice = 'pre_invoice';
    case FinanceApproved = 'finance_approved';
    case Supply = 'supply';
    case Production = 'production';
    case ReadyForDelivery = 'ready_for_delivery';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PreInvoice => 'پیش‌فاکتور',
            self::FinanceApproved => 'تایید مالی',
            self::Supply => 'تامین',
            self::Production => 'تولید',
            self::ReadyForDelivery => 'آماده تحویل',
            self::Completed => 'تحویل شده',
            self::Cancelled => 'لغو شده',
        };
    }

    /**
     * True once the record has passed the pre-invoice phase (i.e. it has been
     * approved by finance and is now a real invoice).
     */
    public function isInvoice(): bool
    {
        return in_array($this, [
            self::FinanceApproved,
            self::Supply,
            self::Production,
            self::ReadyForDelivery,
            self::Completed,
        ], true);
    }

    /**
     * Statuses this one may move to.
     *
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PreInvoice => [self::FinanceApproved, self::Cancelled],
            self::FinanceApproved => [self::Supply, self::Cancelled],
            self::Supply => [self::Production, self::Cancelled],
            self::Production => [self::ReadyForDelivery, self::Cancelled],
            self::ReadyForDelivery => [self::Completed, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
