<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\PriceInquiryRequest;
use App\Models\Supplier;
use App\Support\SupplyAccess;

class PriceInquiryRequestPolicy
{
    public function viewAny(Admin $user): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return true;
        }

        return $user->can('price-inquiries.view');
    }

    public function view(Admin $user, PriceInquiryRequest $request): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canViewPriceInquiry($user, $request);
        }

        return $user->can('price-inquiries.view')
            || $user->can('sales.price-inquiries.view');
    }

    public function attachSupplier(Admin $user, PriceInquiryRequest $request): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canAttachPriceInquirySupplier($user, $request);
        }

        return $user->can('price-inquiries.manage');
    }

    public function detachSupplier(Admin $user, PriceInquiryRequest $request): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canDetachPriceInquirySupplier($user, $request);
        }

        return $user->can('price-inquiries.manage');
    }

    public function saveQuote(Admin $user, PriceInquiryRequest $request, Supplier $supplier): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canSavePriceInquiryQuote($user, $request, $supplier);
        }

        return $user->can('price-inquiries.manage');
    }

    public function scopeForUser($query, Admin $user)
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::scopePriceInquiries($query, $user);
        }

        return $query;
    }
}
