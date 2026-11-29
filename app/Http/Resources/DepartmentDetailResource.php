<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class DepartmentDetailResource extends DepartmentResource
{
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'roles' => $this->whenLoaded('admins', function () {
                return $this->admins
                    ->flatMap(fn ($admin) => $admin->roles->map(fn ($role) => [
                        'role' => $role,
                        'admin' => $admin,
                    ]))
                    ->groupBy(fn ($row) => $row['role']->name)
                    ->map(fn ($rows, $roleName) => [
                        'role' => $roleName,
                        'users' => $rows->map(fn ($row) => [
                            'id' => $row['admin']->id,
                            'full_name' => trim($row['admin']->first_name.' '.$row['admin']->last_name),
                            'email' => $row['admin']->email,
                        ])->values(),
                    ])
                    ->values();
            }),
        ]);
    }
}
