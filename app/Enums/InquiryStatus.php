<?php

namespace App\Enums;

enum InquiryStatus: string
{
    case SupplierAssignment = 'supplier_assignment';
    case Pricing = 'pricing';
    case Pending = 'pending';
    case Review = 'review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
}
