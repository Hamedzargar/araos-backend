<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\DesignFinalBrief;
use App\Models\DesignProject;
use App\Models\InvoiceItemComponent;
use Illuminate\Support\Collection;

class DesignAccess
{
    public const VIEW = 'design-projects.view';

    public const MANAGE = 'design-projects.manage';

    public const MANAGE_OWN = 'design-projects.manage.own';

    public static function isSuperAdmin(Admin $admin): bool
    {
        return $admin->hasRole('super-admin');
    }

    /**
     * @return Collection<int, string>
     */
    public static function permissionNames(Admin $admin): Collection
    {
        return $admin->getAllPermissions()->pluck('name');
    }

    public static function hasPermission(Admin $admin, string $permission): bool
    {
        return self::permissionNames($admin)->contains($permission);
    }

    public static function canManageAll(Admin $admin): bool
    {
        return self::isSuperAdmin($admin) || self::hasPermission($admin, self::MANAGE);
    }

    public static function canManageOwn(Admin $admin): bool
    {
        return self::canManageAll($admin) || self::hasPermission($admin, self::MANAGE_OWN);
    }

    public static function canView(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::hasPermission($admin, self::VIEW)
            || self::canManageOwn($admin);
    }

    public static function canTake(Admin $admin, InvoiceItemComponent|DesignFinalBrief $target): bool
    {
        if (! self::canManageOwn($admin)) {
            return false;
        }

        return $target->assigned_admin_id === null;
    }

    public static function canEdit(Admin $admin, InvoiceItemComponent|DesignFinalBrief $target): bool
    {
        if (self::canManageAll($admin)) {
            return true;
        }

        return self::canManageOwn($admin)
            && $target->assigned_admin_id === $admin->id;
    }

    public static function canAssign(Admin $admin): bool
    {
        return self::canManageAll($admin);
    }

    public static function canApprovePart(Admin $admin, DesignProject $project, string $part): bool
    {
        if (self::canManageAll($admin)) {
            return true;
        }

        if (! self::canManageOwn($admin)) {
            return false;
        }

        if ($part === 'final_brief') {
            $brief = $project->finalBrief;

            return $brief !== null && $brief->assigned_admin_id === $admin->id;
        }

        $rows = $project->componentsForPart($part);

        return $rows->isNotEmpty()
            && $rows->every(fn (InvoiceItemComponent $row) => $row->assigned_admin_id === $admin->id);
    }

    public static function isEligibleAdmin(Admin $admin): bool
    {
        if (! $admin->is_active) {
            return false;
        }

        return self::canManageOwn($admin);
    }
}
