<?php

namespace App\Enums;

enum OrganizationalUnit: string
{
    case MarketingPr = 'marketing_pr';
    case Hr = 'hr';
    case Ceo = 'ceo';
    case ProcurementOther = 'procurement_other';

    public function label(): string
    {
        return match ($this) {
            self::MarketingPr => 'Marketing / PR',
            self::Hr => 'HR',
            self::Ceo => 'مدیرعامل',
            self::ProcurementOther => 'تدارکات و سایر',
        };
    }
}
