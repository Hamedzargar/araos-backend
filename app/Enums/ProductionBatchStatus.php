<?php

namespace App\Enums;

enum ProductionBatchStatus: string
{
    case WaitingForWarehouseReceipt = 'waiting_for_warehouse_receipt';
    case WaitingForProductionLine = 'waiting_for_production_line';
    case WaitingForStart = 'waiting_for_start';
    case Started = 'started';
    case Paused = 'paused';
    case Completed = 'completed';
    case Stopped = 'stopped';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::WaitingForWarehouseReceipt => 'در انتظار دریافت اقلام از انبار',
            self::WaitingForProductionLine => 'در انتظار خط تولید',
            self::WaitingForStart => 'در انتظار شروع',
            self::Started => 'شروع شده',
            self::Paused => 'متوقف موقت',
            self::Completed => 'تکمیل شده',
            self::Stopped => 'متوقف شده',
            self::Cancelled => 'لغو شده',
        };
    }
}
