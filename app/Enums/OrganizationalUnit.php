<?php

namespace App\Enums;

enum OrganizationalUnit: string
{
    case Hr = 'hr';
    case PublicRelations = 'public_relations';
    case Marketing = 'marketing';
    case Sales = 'sales';
    case Procurement = 'procurement';
    case CeoOffice = 'ceo_office';
    case Finance = 'finance';
    case Accounting = 'accounting';
    case Legal = 'legal';
    case It = 'it';
    case Operations = 'operations';
    case Planning = 'planning';
    case Rnd = 'rnd';
    case Support = 'support';
    case QualityControl = 'quality_control';
    case ProjectManagement = 'project_management';
    case BusinessDevelopment = 'business_development';
    case CustomerAffairs = 'customer_affairs';
    case Security = 'security';
    case Hse = 'hse';
    case Training = 'training';
    case Documentation = 'documentation';
    case Administrative = 'administrative';
    case Commercial = 'commercial';
    case Logistics = 'logistics';
    case Warehousing = 'warehousing';
    case Strategy = 'strategy';
    case Supervision = 'supervision';
    case InternationalRelations = 'international_relations';
    case Protocol = 'protocol';

    public function label(): string
    {
        return match ($this) {
            self::Hr => 'منابع انسانی',
            self::PublicRelations => 'روابط عمومی',
            self::Marketing => 'مارکتینگ',
            self::Sales => 'فروش',
            self::Procurement => 'تدارکات',
            self::CeoOffice => 'دفتر مدیرعامل',
            self::Finance => 'مالی',
            self::Accounting => 'حسابداری',
            self::Legal => 'حقوقی',
            self::It => 'فناوری اطلاعات',
            self::Operations => 'عملیات',
            self::Planning => 'برنامه‌ریزی',
            self::Rnd => 'تحقیق و توسعه',
            self::Support => 'پشتیبانی',
            self::QualityControl => 'کنترل کیفیت',
            self::ProjectManagement => 'مدیریت پروژه',
            self::BusinessDevelopment => 'توسعه کسب‌وکار',
            self::CustomerAffairs => 'امور مشتریان',
            self::Security => 'حراست',
            self::Hse => 'HSE',
            self::Training => 'آموزش',
            self::Documentation => 'مستندسازی',
            self::Administrative => 'اداری',
            self::Commercial => 'بازرگانی',
            self::Logistics => 'لجستیک',
            self::Warehousing => 'انبارداری',
            self::Strategy => 'استراتژی',
            self::Supervision => 'نظارت',
            self::InternationalRelations => 'روابط بین‌الملل',
            self::Protocol => 'تشریفات',
        };
    }
}
