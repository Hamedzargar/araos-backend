<?php

namespace App\Enums;

enum CreditStatus: string
{
    case Requested = 'requested';
    case CustomerConfirmed = 'customer_confirmed';
    case SignedDocumentUploaded = 'signed_document_uploaded';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Consumed = 'consumed';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'درخواست شده',
            self::CustomerConfirmed => 'تایید مشتری',
            self::SignedDocumentUploaded => 'مدارک امضا شده',
            self::Approved => 'تایید شده',
            self::Rejected => 'رد شده',
            self::Consumed => 'مصرف شده',
            self::Paid => 'پرداخت شده',
            self::Cancelled => 'لغو شده',
        };
    }
}
