<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Department;
use App\Models\Inquiry;

class InquiryPolicy
{
    /**
     * Determine whether the user can view any inquiries.
     */
    public function viewAny(Admin $user): bool
    {
        return $user->can('inquiries.view');
    }

    /**
     * Determine whether the user can view the inquiry.
     */
    public function view(Admin $user, Inquiry $inquiry): bool
    {
        if (! $user->can('inquiries.view')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $inquiry->department_id ?? $inquiry->product?->department_id);
    }

    /**
     * Determine whether the user can create inquiries.
     */
    public function create(Admin $user): bool
    {
        return $user->can('inquiries.create');
    }

    /**
     * Determine whether the user can update the inquiry.
     */
    public function update(Admin $user, Inquiry $inquiry): bool
    {
        if (! $user->can('inquiries.edit')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $inquiry->department_id ?? $inquiry->product?->department_id);
    }

    /**
     * Determine whether the user can delete the inquiry.
     */
    public function delete(Admin $user, Inquiry $inquiry): bool
    {
        if (! $user->can('inquiries.delete')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $inquiry->department_id ?? $inquiry->product?->department_id);
    }

    /**
     * Determine whether the user can submit inquiry responses.
     */
    public function submit(Admin $user, Inquiry $inquiry): bool
    {
        if (! $user->can('inquiries.submit')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $inquiry->department_id ?? $inquiry->product?->department_id);
    }

    /**
     * Determine whether the user can cancel the inquiry.
     */
    public function cancel(Admin $user, Inquiry $inquiry): bool
    {
        if (! $user->can('inquiries.cancel')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $inquiry->department_id ?? $inquiry->product?->department_id);
    }

    /**
     * Determine whether the user can create manual inquiries.
     */
    public function createManual(Admin $user): bool
    {
        return $user->can('inquiries.manual.create');
    }

    /**
     * Determine whether the user can assign suppliers to the inquiry.
     */
    public function assignSuppliers(Admin $user, Inquiry $inquiry): bool
    {
        if (! $user->can('inquiries.edit')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $inquiry->department_id ?? $inquiry->product?->department_id);
    }

    /**
     * Determine whether the user can save pricing for an inquiry supplier.
     */
    public function savePricing(Admin $user, Inquiry $inquiry): bool
    {
        if (! $user->can('inquiries.submit')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $inquiry->department_id ?? $inquiry->product?->department_id);
    }

    /**
     * Determine whether the user can finalize pricing (pricing → review).
     */
    public function finalizePricing(Admin $user, Inquiry $inquiry): bool
    {
        if (! $user->can('inquiries.submit')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $inquiry->department_id ?? $inquiry->product?->department_id);
    }

    /**
     * Determine whether the user can approve the inquiry.
     */
    public function approve(Admin $user, Inquiry $inquiry): bool
    {
        if (! $user->can('inquiries.edit')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $inquiry->department_id ?? $inquiry->product?->department_id);
    }

    /**
     * Determine whether the user can reject all suppliers on the inquiry.
     */
    public function rejectAll(Admin $user, Inquiry $inquiry): bool
    {
        if (! $user->can('inquiries.edit')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $inquiry->department_id ?? $inquiry->product?->department_id);
    }

    /**
     * Check if user has access to the department based on their role.
     * Manager: full access to department records
     * Specialist/Member: only own records (created_by = user_id)
     * Viewer: read-only access to department records
     */
    protected function checkDepartmentScope(Admin $user, ?int $departmentId): bool
    {
        if (! $departmentId) {
            return true; // No department constraint
        }

        $role = $user->getRoleInDepartment($departmentId);

        return match ($role) {
            'manager' => true,
            'specialist', 'member' => $this->isOwnRecord($user, $departmentId),
            'viewer' => true, // Viewers can view all in department
            default => false,
        };
    }

    /**
     * Check if the record belongs to the user (for specialist/member roles).
     * This should be overridden by specific policies based on the model.
     */
    protected function isOwnRecord(Admin $user, int $departmentId): bool
    {
        // Default implementation - override in specific policies
        return true;
    }

    /**
     * Scope query to only include records the user can access.
     */
    public function scopeForUser($query, Admin $user)
    {
        if ($user->hasRole('super-admin')) {
            return $query;
        }

        $departmentIds = $user->getTeamDepartments()->pluck('id')->toArray();

        if (empty($departmentIds)) {
            return $query->whereRaw('1 = 0'); // No access
        }

        return $query->where(function ($q) use ($user, $departmentIds) {
            foreach ($departmentIds as $deptId) {
                $role = $user->getRoleInDepartment($deptId);

                $q->orWhere(function ($subQ) use ($user, $deptId, $role) {
                    $subQ->where('department_id', $deptId);

                    if (in_array($role, ['specialist', 'member'])) {
                        $subQ->where('created_by', $user->id);
                    }
                });
            }
        });
    }
}
