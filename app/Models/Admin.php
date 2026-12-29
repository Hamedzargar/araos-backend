<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Permission\Models\Permission;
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

    protected $attributes = ['is_active' => true];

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
     * Departments the admin belongs to (grouping only).
     */
    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class, 'department_admin')->withTimestamps();
    }

    /**
     * Restrict the query to admins sharing at least one department with the
     * actor. Super-admins and actors without departments are not restricted.
     */
    public function scopeInSameDepartmentsAs(Builder $query, Admin $actor): Builder
    {
        if ($actor->hasRole('super-admin')) {
            return $query;
        }

        $departmentIds = $actor->departments()->pluck('departments.id');

        if ($departmentIds->isEmpty()) {
            return $query;
        }

        return $query->whereHas(
            'departments',
            fn (Builder $department) => $department->whereIn('departments.id', $departmentIds),
        );
    }

    /**
     * Union of the modules granted by the admin's roles.
     *
     * @return array<int, string>
     */
    public function modules(): array
    {
        return $this->roles
            ->flatMap(fn ($role) => $role->modules ?? [])
            ->unique()
            ->values()
            ->all();
    }
}
