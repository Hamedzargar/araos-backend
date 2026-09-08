<?php

namespace App\Enums;

enum InquirySupplierStatus: string
{
    case Pending = 'pending';
    case Submitted = 'submitted';
    case Declined = 'declined';
    case Expired = 'expired';
}
