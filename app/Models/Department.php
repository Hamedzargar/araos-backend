<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Permission\Models\Role;

class Department extends Model
{
    use HasFactory;

    protected $table = 'departments';

    protected $fillable = ['name', 'slug', 'description', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Get admins who have a role in this department (via Spatie Teams).
     * Uses model_has_roles with team_id = department id.
     */
    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(Admin::class, 'model_has_roles', 'team_id', 'model_id')
            ->where('model_type', Admin::class)
            ->whereHas('roles', function ($query) {
                $query->where('guard_name', 'admin-api');
            })
            ->withPivot('role_id')
            ->withTimestamps();
    }

    /**
     * Get admins with a specific role in this department.
     */
    public function adminsWithRole(string $role): BelongsToMany
    {
        return $this->admins()->whereHas('roles', function ($query) use ($role) {
            $query->where('name', $role);
        });
    }

    /**
     * Get all roles assigned in this department (team).
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'model_has_roles', 'team_id', 'role_id')
            ->where('model_type', Admin::class)
            ->where('guard_name', 'admin-api')
            ->withTimestamps();
    }
}