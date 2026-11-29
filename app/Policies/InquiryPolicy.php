<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Inquiry;

class InquiryPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('inquiries.view') || $user->can('inquiries.view.own');
    }

    public function view(Admin $user, Inquiry $inquiry): bool
    {
        return $this->allows($user, 'inquiries.view', $inquiry->created_by);
    }

    public function create(Admin $user): bool
    {
        return $user->can('inquiries.create');
    }

    public function update(Admin $user, Inquiry $inquiry): bool
    {
        return $this->allows($user, 'inquiries.edit', $inquiry->created_by);
    }

    public function delete(Admin $user, Inquiry $inquiry): bool
    {
        return $this->allows($user, 'inquiries.delete', $inquiry->created_by);
    }

    public function submit(Admin $user, Inquiry $inquiry): bool
    {
        return $this->allows($user, 'inquiries.submit', $inquiry->created_by);
    }

    public function cancel(Admin $user, Inquiry $inquiry): bool
    {
        return $this->allows($user, 'inquiries.cancel', $inquiry->created_by);
    }

    public function assignSuppliers(Admin $user, Inquiry $inquiry): bool
    {
        return $this->allows($user, 'inquiries.edit', $inquiry->created_by);
    }

    public function savePricing(Admin $user, Inquiry $inquiry): bool
    {
        return $this->allows($user, 'inquiries.submit', $inquiry->created_by);
    }

    public function finalizePricing(Admin $user, Inquiry $inquiry): bool
    {
        return $this->allows($user, 'inquiries.submit', $inquiry->created_by);
    }

    public function approve(Admin $user, Inquiry $inquiry): bool
    {
        return $this->allows($user, 'inquiries.edit', $inquiry->created_by);
    }

    public function rejectAll(Admin $user, Inquiry $inquiry): bool
    {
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

    public function scopeForUser($query, Admin $user)
    {
        if ($user->hasRole('super-admin')) {
            return $query;
        }

        $permissions = $user->getAllPermissions()->pluck('name');

        if ($permissions->contains('inquiries.view')) {
            return $query;
        }

        if ($permissions->contains('inquiries.view.own')) {
            return $query->where('created_by', $user->id);
        }

        return $query->whereRaw('1 = 0');
    }
}
