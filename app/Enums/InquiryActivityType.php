<?php

namespace App\Enums;

enum InquiryActivityType: string
{
    case SupplierAdded = 'supplier_added';
    case QuoteSubmitted = 'quote_submitted';
    case QuoteUpdated = 'quote_updated';

    public function label(): string
    {
        return match ($this) {
            self::SupplierAdded => 'تامین کننده جدید',
            self::QuoteSubmitted => 'پاسخ جدید',
            self::QuoteUpdated => 'تغییر پاسخ',
        };
    }
}
