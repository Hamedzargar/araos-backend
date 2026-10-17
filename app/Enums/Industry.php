<?php

namespace App\Enums;

enum Industry: string
{
    case BankingInsuranceFinancial = 'banking_insurance_financial';
    case Startup = 'startup';
    case PetrochemicalOilGasPharma = 'petrochemical_oil_gas_pharma';
    case IndustrialManufacturing = 'industrial_manufacturing';
    case ItTech = 'it_tech';
    case Fmcg = 'fmcg';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::BankingInsuranceFinancial => 'بانک - بیمه - موسسات مالی',
            self::Startup => 'استارتاپ',
            self::PetrochemicalOilGasPharma => 'پتروشیمی - نفت و گاز - دارویی و سلامت',
            self::IndustrialManufacturing => 'صنعتی – تولیدی',
            self::ItTech => 'IT - TECH',
            self::Fmcg => 'FMCG',
            self::Other => 'سایر',
        };
    }
}
