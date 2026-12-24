<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;

#[PreserveKeys]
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
            'is_super_admin' => $this->hasRole('super-admin'),
            'modules' => $this->whenLoaded('globalRoles', function () {
                if ($this->hasRole('super-admin')) {
                    return array_keys(config('permissions', []));
                }

                return $this->globalRoles
                    ->flatMap(fn ($role) => $role->modules ?? [])
                    ->unique()
                    ->values();
            }),
            'permissions' => $this->whenLoaded('globalRoles', function () {
                if ($this->hasRole('super-admin')) {
                    return ['*'];
                }

                $rolePermissions = $this->globalRoles
                    ->flatMap(fn ($role) => $role->permissions->pluck('name'));

                $direct = $this->relationLoaded('directPermissions')
                    ? $this->directPermissions->pluck('name')
                    : collect();

                $permissions = $rolePermissions->merge($direct)->unique();

                if ($permissions->contains('sales.leads.super-negotiator')) {
                    $permissions->push('marketing.leads.view');
                }

                return $permissions->unique()->values();
            }),
            'departments' => $this->whenLoaded('departments', fn () => $this->departments->map(fn ($department) => [
                'id' => $department->id,
                'key' => $department->slug,
                'name' => $department->name,
            ])->values()),
            'direct_permissions' => $this->whenLoaded('directPermissions', function () {
                return $this->directPermissions->pluck('name')->toArray();
            }),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'updated_at' => JalaliDate::toJalaliDateTime($this->updated_at),
        ];
    }
}
