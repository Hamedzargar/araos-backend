<?php

namespace App\Enums;

enum InquiryStatus: string
{
    case Pending = 'pending';
    case Submitted = 'submitted';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
}
