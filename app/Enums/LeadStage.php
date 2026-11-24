<?php

namespace App\Enums;

enum LeadStage: string
{
    case Lead = 'lead';
    case BasePool = 'base_pool';
    case AssignedToAdmin = 'assigned_to_admin';
    case ReachedToSale = 'reached_to_sale';
    case SaleAssigned = 'sale_assigned';
    case SaleManager = 'sale_manager';
    case PreInvoice = 'pre_invoice';
    case Invoiced = 'invoiced';
    case ColdPool = 'cold_pool';
    case DeathPool = 'death_pool';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Lead => 'لید',
            self::BasePool => 'استخر پایه',
            self::AssignedToAdmin => 'تخصیص‌یافته به ادمین',
            self::ReachedToSale => 'رسیده به واحد فروش',
            self::SaleAssigned => 'تخصیص‌یافته به فروش',
            self::SaleManager => 'مدیر فروش',
            self::PreInvoice => 'پیش‌فاکتور',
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
            self::BasePool => 10,
            self::AssignedToAdmin => 30,
            self::ReachedToSale => 50,
            self::SaleAssigned => 60,
            self::SaleManager => 70,
            self::PreInvoice => 90,
            self::Invoiced => 100,
            self::ColdPool, self::DeathPool, self::Cancelled => 0,
        };
    }

    /**
     * The next stage in the linear pipeline, or null for terminal/off-track
     * stages. `sale_manager` is reached via SLA (not linearly) but finalizing it
     * still produces a pre-invoice. `pre_invoice` becomes `invoiced` when the
     * order is confirmed (not via finalize).
     */
    public function next(): ?self
    {
        return match ($this) {
            self::Lead => self::BasePool,
            self::BasePool => self::AssignedToAdmin,
            self::AssignedToAdmin => self::ReachedToSale,
            self::ReachedToSale => self::SaleAssigned,
            self::SaleAssigned => self::PreInvoice,
            self::SaleManager => self::PreInvoice,
            self::PreInvoice, self::Invoiced, self::ColdPool, self::DeathPool, self::Cancelled => null,
        };
    }

    /**
     * Stages owned by the marketing department (the admin cartable). Once a
     * lead reaches sale it leaves this set.
     *
     * @return array<int, string>
     */
    public static function marketingStages(): array
    {
        return [
            self::Lead->value,
            self::BasePool->value,
            self::AssignedToAdmin->value,
        ];
    }

    /**
     * Stages owned by the sales department (after marketing hands the lead over).
     *
     * @return array<int, string>
     */
    public static function saleStages(): array
    {
        return [
            self::ReachedToSale->value,
            self::SaleAssigned->value,
            self::SaleManager->value,
            self::PreInvoice->value,
            self::Invoiced->value,
        ];
    }

    /**
     * Active (non-terminal) stages that carry an SLA deadline.
     *
     * @return array<int, string>
     */
    public static function slaStages(): array
    {
        return [
            self::Lead->value,
            self::BasePool->value,
            self::AssignedToAdmin->value,
            self::ReachedToSale->value,
            self::SaleAssigned->value,
            self::SaleManager->value,
        ];
    }
}
