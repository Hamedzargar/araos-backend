<?php

namespace App\Enums;

enum SupplyOrderWarehouseStatus: string
{
    case Accepted = 'accepted';
    case AcceptedWithIssues = 'accepted_with_issues';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Accepted => 'تایید شده',
            self::AcceptedWithIssues => 'تایید با کسری/آسیب',
            self::Rejected => 'رد شده',
        };
    }
}
