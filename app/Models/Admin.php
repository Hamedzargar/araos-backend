<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['first_name', 'last_name', 'email', 'phone', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class Admin extends Authenticatable implements HasMedia
{
    use HasApiTokens, HasAuditLog, HasFactory, HasRoles, InteractsWithMedia, Notifiable;

    /**
     * Specify the guard for Spatie Roles & Permissions.
     */
    protected string $guard_name = 'admin-api';

    /**
     * The accessors to append to the model's array form.
     */
    protected $appends = ['status'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => JalaliDateTime::class,
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get the admin's status as a string.
     */
    public function getStatusAttribute(): string
    {
        return $this->is_active ? 'active' : 'suspended';
    }

    /**
     * Global roles (team_id = null), not affected by the current Spatie team context.
     */
    public function globalRoles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'model_has_roles', 'model_id', 'role_id')
            ->where('model_has_roles.model_type', static::class)
            ->whereNull('model_has_roles.team_id')
            ->where('roles.guard_name', $this->guard_name);
    }

    /**
     * Department-scoped roles (team_id = department id), not affected by the current Spatie team context.
     */
    public function departmentRoles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'model_has_roles', 'model_id', 'role_id')
            ->where('model_has_roles.model_type', static::class)
            ->whereNotNull('model_has_roles.team_id')
            ->where('roles.guard_name', $this->guard_name)
            ->withPivot('team_id');
    }

    /**
     * Direct (custom) permissions granted globally (team_id = null), not affected by the current Spatie team context.
     */
    public function directPermissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'model_has_permissions', 'model_id', 'permission_id')
            ->where('model_has_permissions.model_type', static::class)
            ->whereNull('model_has_permissions.team_id')
            ->where('permissions.guard_name', $this->guard_name);
    }

    /**
     * Get the user's role in a specific department using Spatie Teams.
     * This replaces the pivot-based role lookup.
     */
    public function getRoleInDepartment(int $departmentId): ?string
    {
        // Check Spatie team-based roles - use model_has_roles.team_id (pivot table) for team-scoped roles
        // Need to set team context temporarily to bypass the roles() scope
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($departmentId);

        $role = $this->roles()
            ->where('guard_name', $this->guard_name)
            ->value('name');

        setPermissionsTeamId($previousTeamId);

        return $role;
    }

    /**
     * Check if user has a specific role in a department (Spatie Teams).
     */
    public function hasRoleInDepartment(string $role, int $departmentId): bool
    {
        // Check Spatie Teams - use model_has_roles.team_id
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($departmentId);

        $hasRole = $this->roles()
            ->where('guard_name', $this->guard_name)
            ->where('name', $role)
            ->exists();

        setPermissionsTeamId($previousTeamId);

        return $hasRole;
    }

    /**
     * Check if the user has the permission in ANY of their departments
     * (or globally). Used when no specific department context is provided.
     */
    public function hasPermissionInAnyDepartment(string $permission): bool
    {
        // Global (direct) permissions first
        if ($this->hasPermissionTo($permission)) {
            return true;
        }

        // Check through department-scoped roles
        return \DB::table('model_has_roles')
            ->join('roles', 'model_has_roles.role_id', '=', 'roles.id')
            ->join('role_has_permissions', 'roles.id', '=', 'role_has_permissions.role_id')
            ->join('permissions', 'role_has_permissions.permission_id', '=', 'permissions.id')
            ->where('model_has_roles.model_type', static::class)
            ->where('model_has_roles.model_id', $this->getKey())
            ->where('roles.guard_name', $this->guard_name)
            ->whereNotNull('model_has_roles.team_id')
            ->where('permissions.name', $permission)
            ->exists();
    }

    /**
     * Assign a role to the user in a specific department (Spatie Teams).
     */
    public function assignRoleInDepartment(string $role, int $departmentId): void
    {
        setPermissionsTeamId($departmentId);
        $this->assignRole($role);
        setPermissionsTeamId(null);
    }

    /**
     * Remove a role from the user in a specific department (Spatie Teams).
     */
    public function removeRoleInDepartment(string $role, int $departmentId): void
    {
        setPermissionsTeamId($departmentId);
        $this->removeRole($role);
        setPermissionsTeamId(null);
    }

    /**
     * Sync roles for a user in a department (Spatie Teams).
     * Replaces the old syncDepartments logic.
     */
    public function syncDepartmentRoles(array $departmentRoles): void
    {
        // $departmentRoles = [department_id => 'role_name', ...]

        // Get current team roles directly from model_has_roles table
        // Use distinct on team_id to get first role per team
        $currentTeamRoles = \DB::table('model_has_roles')
            ->join('roles', 'model_has_roles.role_id', '=', 'roles.id')
            ->where('model_has_roles.model_type', static::class)
            ->where('model_has_roles.model_id', $this->getKey())
            ->where('roles.guard_name', $this->guard_name)
            ->whereNotNull('model_has_roles.team_id')
            ->select(\DB::raw('DISTINCT ON (model_has_roles.team_id) roles.name, model_has_roles.team_id'))
            ->orderBy('model_has_roles.team_id')
            ->pluck('roles.name', 'model_has_roles.team_id')
            ->toArray();

        // Determine roles to add/remove
        $allDepartmentIds = array_unique(array_merge(array_keys($currentTeamRoles), array_keys($departmentRoles)));

        foreach ($allDepartmentIds as $deptId) {
            $newRole = $departmentRoles[$deptId] ?? null;
            $oldRole = $currentTeamRoles[$deptId] ?? null;

            if ($newRole && $newRole !== $oldRole) {
                // Remove old role if exists
                if ($oldRole) {
                    $this->removeRoleInDepartment($oldRole, $deptId);
                }
                // Assign new role
                $this->assignRoleInDepartment($newRole, $deptId);
            } elseif (! $newRole && $oldRole) {
                // Role removed
                $this->removeRoleInDepartment($oldRole, $deptId);
            }
        }
    }

    /**
     * Get all departments where user has a role (via Spatie Teams).
     */
    public function getTeamDepartments(): Collection
    {
        $departmentIds = $this->roles()
            ->whereNotNull('model_has_roles.team_id')
            ->where('guard_name', $this->guard_name)
            ->pluck('model_has_roles.team_id')
            ->unique()
            ->toArray();

        return Department::whereIn('id', $departmentIds)->get();
    }

    /**
     * Check if user has a specific role in a department (Spatie Teams).
     * Legacy method - kept for backward compatibility.
     */
    public function hasDepartmentRole(int $departmentId, string $role): bool
    {
        return $this->hasRoleInDepartment($role, $departmentId);
    }

    /**
     * Get all roles for a user in a department (Spatie Teams).
     * Legacy method - kept for backward compatibility.
     */
    public function getDepartmentRoles(int $departmentId): array
    {
        $teamRole = $this->getRoleInDepartment($departmentId);

        return $teamRole ? [$teamRole] : [];
    }
}
