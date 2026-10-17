<?php

namespace App\Enums;

enum LeadStage: string
{
    case Lead = 'lead';
    case BasePool = 'base_pool';
    case AssignedToAdmin = 'assigned_to_admin';
    case ReachedToSale = 'reached_to_sale';
    case ShowroomMeeting = 'showroom_meeting';
    case SaleManager = 'sale_manager';
    case Invoice = 'invoice';
    case ColdPool = 'cold_pool';
    case DeathPool = 'death_pool';

    public function label(): string
    {
        return match ($this) {
            self::Lead => 'لید',
            self::BasePool => 'استخر پایه',
            self::AssignedToAdmin => 'تخصیص‌یافته به ادمین',
            self::ReachedToSale => 'رسیده به واحد فروش',
            self::ShowroomMeeting => 'شوروم/ملاقات',
            self::SaleManager => 'مدیر فروش',
            self::Invoice => 'فاکتور شده',
            self::ColdPool => 'استخر سرد',
            self::DeathPool => 'استخر مرگ',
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
            self::ShowroomMeeting => 70,
            self::SaleManager => 80,
            self::Invoice => 100,
            self::ColdPool, self::DeathPool => 0,
        };
    }

    /**
     * The next stage in the linear pipeline, or null for terminal/off-track
     * stages (Invoice, Cold Pool, Death Pool).
     */
    public function next(): ?self
    {
        return match ($this) {
            self::Lead => self::BasePool,
            self::BasePool => self::AssignedToAdmin,
            self::AssignedToAdmin => self::ReachedToSale,
            self::ReachedToSale => self::ShowroomMeeting,
            self::ShowroomMeeting => self::SaleManager,
            self::SaleManager => self::Invoice,
            self::Invoice, self::ColdPool, self::DeathPool => null,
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
            self::ShowroomMeeting->value,
            self::SaleManager->value,
            self::Invoice->value,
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
            self::ShowroomMeeting->value,
            self::SaleManager->value,
        ];
    }
}
