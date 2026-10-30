<?php

namespace App\Http\Resources;

use App\Models\Department;
use App\Support\JalaliDate;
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
            'full_name' => $this->first_name.' '.$this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'email_verified_at' => JalaliDate::toJalaliDateTime($this->email_verified_at),
            'is_active' => $this->is_active,
            'status' => $this->status,
            'roles' => $this->globalRoles->pluck('name')->toArray(),
            'department_roles' => $this->whenLoaded('departmentRoles', function () {
                return $this->departmentRoles
                    ->groupBy('pivot.team_id')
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
            'direct_permissions' => $this->whenLoaded('directPermissions', function () {
                return $this->directPermissions->pluck('name')->toArray();
            }),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'updated_at' => JalaliDate::toJalaliDateTime($this->updated_at),
        ];
    }
}
