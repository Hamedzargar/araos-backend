<?php

namespace App\Enums;

enum ProductionUnitStatus: string
{
    case Queued = 'queued';
    case Assembled = 'assembled';
    case QcPassed = 'qc_passed';
    case Scrap = 'scrap';
    case Stopped = 'stopped';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'در صف',
            self::Assembled => 'مونتاژ شده',
            self::QcPassed => 'کنترل کیفیت شده',
            self::Scrap => 'ضایعات',
            self::Stopped => 'متوقف شده',
        };
    }
}
