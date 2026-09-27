<?php

namespace App\Enums;

enum InquiryStatus: string
{
    case SupplierAssignment = 'supplier_assignment';
    case Pricing = 'pricing';
    case Review = 'review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
}
