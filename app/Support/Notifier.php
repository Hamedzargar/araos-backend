<?php

namespace App\Support;

use App\Models\Admin;
use App\Notifications\DomainNotification;
use Illuminate\Support\Collection;

/**
 * Recipient resolution and dispatch helpers for catalog notifications.
 */
class Notifier
{
    public static function actor(): ?Admin
    {
        $user = auth('admin-api')->user();

        return $user instanceof Admin ? $user : null;
    }

    public static function toAdmin(?Admin $admin, DomainNotification $notification, ?Admin $actor = null): void
    {
        if ($admin === null) {
            return;
        }

        if ($actor !== null && $admin->getKey() === $actor->getKey()) {
            return;
        }

        $admin->notify($notification);
    }

    /**
     * @param  iterable<Admin|null>  $admins
     */
    public static function toAdmins(iterable $admins, DomainNotification $notification, ?Admin $actor = null): void
    {
        collect($admins)
            ->filter(fn ($admin) => $admin instanceof Admin)
            ->unique(fn (Admin $admin) => $admin->getKey())
            ->reject(fn (Admin $admin) => $actor !== null && $admin->getKey() === $actor->getKey())
            ->each(fn (Admin $admin) => $admin->notify($notification));
    }

    /**
     * @return Collection<int, Admin>
     */
    public static function activeAdmins(): Collection
    {
        return Admin::query()->where('is_active', true)->get();
    }

    /**
     * Active admins holding at least one of the given permissions.
     *
     * @return Collection<int, Admin>
     */
    public static function withPermission(string ...$permissions): Collection
    {
        return Admin::query()
            ->where('is_active', true)
            ->get()
            ->filter(fn (Admin $admin) => collect($permissions)->contains(
                fn (string $permission) => $admin->can($permission)
            ))
            ->values();
    }

    /**
     * Active admins holding at least one of the given global roles.
     *
     * @param  array<int, string>  $roles
     * @return Collection<int, Admin>
     */
    public static function withRole(array $roles): Collection
    {
        return Admin::query()
            ->where('is_active', true)
            ->whereHas('globalRoles', fn ($query) => $query->whereIn('name', $roles))
            ->get();
    }
}
