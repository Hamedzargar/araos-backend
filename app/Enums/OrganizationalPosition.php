<?php

namespace App\Enums;

enum OrganizationalPosition: string
{
    case Manager = 'manager';
    case SeniorExpert = 'senior_expert';
    case Consultant = 'consultant';
    case Expert = 'expert';
    case ReferrerOther = 'referrer_other';

    public function label(): string
    {
        return match ($this) {
            self::Manager => 'مدیر',
            self::SeniorExpert => 'کارشناس ارشد',
            self::Consultant => 'مشاور',
            self::Expert => 'کارشناس',
            self::ReferrerOther => 'معرف و سایر',
        };
    }
}
