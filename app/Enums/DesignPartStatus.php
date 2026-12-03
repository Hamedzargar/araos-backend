<?php

namespace App\Enums;

enum DesignPartStatus: string
{
    case NotApplicable = 'not_applicable';
    case NotStarted = 'not_started';
    case DesignApproved = 'design_approved';
    case AwaitingSupplier = 'awaiting_supplier';
    case SupplierApproved = 'supplier_approved';
    case SupplierRejected = 'supplier_rejected';

    public function label(): string
    {
        return match ($this) {
            self::NotApplicable => 'موردی ندارد',
            self::NotStarted => 'انجام نشده',
            self::DesignApproved => 'تایید شده دیزاین',
            self::AwaitingSupplier => 'در انتظار تایید تامین',
            self::SupplierApproved => 'تایید شده تامین',
            self::SupplierRejected => 'رد شده تامین',
        };
    }

    /**
     * The checklist action for a status, shared by the part rows and the
     * per-component rows.
     *
     * @return array{key: string, label: string}
     */
    public function action(): array
    {
        return match ($this) {
            self::NotApplicable => ['key' => 'none', 'label' => '—'],
            self::NotStarted => ['key' => 'review', 'label' => 'بررسی'],
            self::DesignApproved, self::AwaitingSupplier => ['key' => 'details', 'label' => 'جزئیات'],
            self::SupplierApproved, self::SupplierRejected => ['key' => 'view', 'label' => 'مشاهده'],
        };
    }
}
