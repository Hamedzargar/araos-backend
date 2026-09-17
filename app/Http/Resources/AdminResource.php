<?php

namespace App\Http\Resources;

use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->first_name . ' ' . $this->last_name,
            'email' => $this->email,
            'email_verified_at' => $this->email_verified_at,
            'is_active' => $this->is_active,
            'status' => $this->status,
            'roles' => $this->getRoleNames(),
            'department_roles' => $this->whenLoaded('roles', function () {
                return $this->roles
                    ->whereNotNull('team_id')
                    ->groupBy('team_id')
                    ->map(function ($roles, $teamId) {
                        $department = Department::find($teamId);
                        if (! $department) {
                            return null;
                        }
                        
                        return [
                            'department_id' => $department->id,
                            'department_name' => $department->name,
                            'department_slug' => $department->slug,
                            'role' => $roles->first()->name,
                        ];
                    })
                    ->filter()
                    ->values();
            }),
            'direct_permissions' => $this->whenLoaded('permissions', function () {
                return $this->permissions
                    ->whereNull('team_id')
                    ->pluck('name')
                    ->toArray();
            }),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}