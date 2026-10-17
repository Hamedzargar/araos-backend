<?php

namespace App\Enums;

enum PurchaseIntent: string
{
    case ApprovedBudgetDefinedTime = 'approved_budget_defined_time';
    case ApproxBudgetDefinedTime = 'approx_budget_defined_time';
    case DefiniteNeedUndefinedTime = 'definite_need_undefined_time';
    case ResearchComparison = 'research_comparison';
    case NoBudgetCuriosity = 'no_budget_curiosity';

    public function label(): string
    {
        return match ($this) {
            self::ApprovedBudgetDefinedTime => 'بودجه مصوب + زمان مشخص',
            self::ApproxBudgetDefinedTime => 'بودجه تقریبی + زمان مشخص',
            self::DefiniteNeedUndefinedTime => 'نیاز قطعی اما زمان نامشخص',
            self::ResearchComparison => 'بررسی، مقایسه و گردآوری اطلاعات',
            self::NoBudgetCuriosity => 'بودجه ندارد، صرفا کنجکاوی',
        };
    }
}
