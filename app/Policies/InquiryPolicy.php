<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Inquiry;
use App\Models\Supplier;
use App\Support\SupplyAccess;

class InquiryPolicy
{
    public function viewAny(Admin $user): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return true;
        }

        return $this->hasRelatedRead($user);
    }

    public function view(Admin $user, Inquiry $inquiry): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canViewInquiry($user, $inquiry);
        }

        return $this->hasRelatedRead($user);
    }

    public function create(Admin $user): bool
    {
        return SupplyAccess::isSupplyManager($user);
    }

    public function update(Admin $user, Inquiry $inquiry): bool
    {
        return SupplyAccess::hasAny($user) && SupplyAccess::isSupplyManager($user);
    }

    public function delete(Admin $user, Inquiry $inquiry): bool
    {
        return SupplyAccess::hasAny($user) && SupplyAccess::isSupplyManager($user);
    }

    public function submit(Admin $user, Inquiry $inquiry): bool
    {
        return SupplyAccess::hasAny($user) && SupplyAccess::isSupplyOfficer($user);
    }

    public function cancel(Admin $user, Inquiry $inquiry): bool
    {
        return SupplyAccess::hasAny($user) && SupplyAccess::canCancelInquiry($user, $inquiry);
    }

    public function assignSuppliers(Admin $user, Inquiry $inquiry): bool
    {
        return SupplyAccess::hasAny($user) && SupplyAccess::canAssignInquirySuppliers($user, $inquiry);
    }

    public function savePricing(Admin $user, Inquiry $inquiry, ?Supplier $supplier = null): bool
    {
        return SupplyAccess::hasAny($user) && SupplyAccess::canSaveInquiryPricing($user, $inquiry, $supplier);
    }

    public function finalizePricing(Admin $user, Inquiry $inquiry): bool
    {
        return SupplyAccess::hasAny($user) && SupplyAccess::canFinalizeInquiryPricing($user, $inquiry);
    }

    public function approve(Admin $user, Inquiry $inquiry): bool
    {
        return SupplyAccess::hasAny($user) && SupplyAccess::canApproveInquiry($user, $inquiry);
    }

    public function rejectAll(Admin $user, Inquiry $inquiry): bool
    {
        return SupplyAccess::hasAny($user) && SupplyAccess::canRejectAllInquiry($user, $inquiry);
    }

    protected function hasRelatedRead(Admin $user): bool
    {
        return $user->getAllPermissions()->pluck('name')->intersect([
            'sales.price-inquiries.view',
            'sales.price-inquiries.manage',
            'price-inquiries.view',
            'price-inquiries.manage',
            'suppliers.view',
            'suppliers.create',
            'suppliers.edit',
            'suppliers.delete',
        ])->isNotEmpty();
    }

    public function scopeForUser($query, Admin $user)
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::scopeInquiries($query, $user);
        }

        if ($user->hasRole('super-admin')) {
            return $query;
        }

        if ($this->hasRelatedRead($user)) {
            return $query;
        }

        return $query->whereRaw('1 = 0');
    }
}
