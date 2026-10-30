<?php

namespace App\Enums;

enum SupplyOrderStageKey: string
{
    case Buying = 'buying';
    case WarehouseDelivery = 'warehouse_delivery';
    case WarehouseApproval = 'warehouse_approval';
    case InvoiceUpload = 'invoice_upload';
    case FinalSettlement = 'final_settlement';

    public function label(): string
    {
        return match ($this) {
            self::Buying => 'خریداری کالا',
            self::WarehouseDelivery => 'تحویل به انبار',
            self::WarehouseApproval => 'تایید انبار',
            self::InvoiceUpload => 'بارگذاری فاکتور',
            self::FinalSettlement => 'تسویه نهایی',
        };
    }
}
