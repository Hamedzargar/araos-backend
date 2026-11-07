<?php

namespace App\Enums;

enum ProductionBatchStatus: string
{
    case WaitingForBomCheck = 'waiting_for_bom_check';
    case WaitingForProductionLine = 'waiting_for_production_line';
    case WaitingForAssemble = 'waiting_for_assemble';
    case Assembling = 'assembling';
    case Paused = 'paused';
    case Completed = 'completed';
    case Stopped = 'stopped';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::WaitingForBomCheck => 'در انتظار تایید اقلام BOM',
            self::WaitingForProductionLine => 'در انتظار خط تولید',
            self::WaitingForAssemble => 'در انتظار اسمبل',
            self::Assembling => 'در حال اسمبل',
            self::Paused => 'متوقف موقت',
            self::Completed => 'تکمیل شده',
            self::Stopped => 'متوقف شده',
            self::Cancelled => 'لغو شده',
        };
    }
}
