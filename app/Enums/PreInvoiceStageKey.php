<?php

namespace App\Enums;

enum PreInvoiceStageKey: string
{
    case Created = 'created';
    case Sla = 'sla';
    case Payment = 'payment';
    case Finance = 'finance';
    case Settlement = 'settlement';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'ثبت پیش‌فاکتور',
            self::Sla => 'بارگذاری SLA توسط مشتری',
            self::Payment => 'ثبت پرداخت',
            self::Finance => 'تایید مالی سفارش',
            self::Settlement => 'تسویه',
        };
    }
}
