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

        return $user->can('inquiries.view')
            || $user->can('inquiries.view.own')
            || $this->hasRelatedRead($user);
    }

    public function view(Admin $user, Inquiry $inquiry): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canViewInquiry($user, $inquiry);
        }

        return $this->allows($user, 'inquiries.view', $inquiry->created_by)
            || $this->hasRelatedRead($user);
    }

    public function create(Admin $user): bool
    {
        return $user->can('inquiries.create');
    }

    public function update(Admin $user, Inquiry $inquiry): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::isSupplyManager($user);
        }

        return $this->allows($user, 'inquiries.edit', $inquiry->created_by);
    }

    public function delete(Admin $user, Inquiry $inquiry): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::isSupplyManager($user);
        }

        return $this->allows($user, 'inquiries.delete', $inquiry->created_by);
    }

    public function submit(Admin $user, Inquiry $inquiry): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::isSupplyOfficer($user);
        }

        return $this->allows($user, 'inquiries.submit', $inquiry->created_by);
    }

    public function cancel(Admin $user, Inquiry $inquiry): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canCancelInquiry($user, $inquiry);
        }

        return $this->allows($user, 'inquiries.cancel', $inquiry->created_by);
    }

    public function assignSuppliers(Admin $user, Inquiry $inquiry): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canAssignInquirySuppliers($user, $inquiry);
        }

        return $this->allows($user, 'inquiries.edit', $inquiry->created_by);
    }

    public function savePricing(Admin $user, Inquiry $inquiry, ?Supplier $supplier = null): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canSaveInquiryPricing($user, $inquiry, $supplier);
        }

        return $this->allows($user, 'inquiries.submit', $inquiry->created_by);
    }

    public function finalizePricing(Admin $user, Inquiry $inquiry): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canFinalizeInquiryPricing($user, $inquiry);
        }

        return $this->allows($user, 'inquiries.submit', $inquiry->created_by);
    }

    public function approve(Admin $user, Inquiry $inquiry): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canApproveInquiry($user, $inquiry);
        }

        return $this->allows($user, 'inquiries.edit', $inquiry->created_by);
    }

    public function rejectAll(Admin $user, Inquiry $inquiry): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canRejectAllInquiry($user, $inquiry);
        }

        return $this->allows($user, 'inquiries.edit', $inquiry->created_by);
    }

    protected function allows(Admin $user, string $permission, ?int $createdBy): bool
    {
        $permissions = $user->getAllPermissions()->pluck('name');

        if ($permissions->contains($permission)) {
            return true;
        }

        if ($permissions->contains($permission.'.own')) {
            return $createdBy === $user->id;
        }

        return false;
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

        $permissions = $user->getAllPermissions()->pluck('name');

        if ($permissions->contains('inquiries.view') || $this->hasRelatedRead($user)) {
            return $query;
        }

        if ($permissions->contains('inquiries.view.own')) {
            return $query->where('created_by', $user->id);
        }

        return $query->whereRaw('1 = 0');
    }
}
