<?php

namespace App\Enums;

enum InquirySupplierStatus: string
{
    case Assigned = 'assigned';
    case PricingSubmitted = 'pricing_submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Expired = 'expired';
}
