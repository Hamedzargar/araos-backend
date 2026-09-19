<?php

namespace App\Events;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Model;

/**
 * A role was assigned to an admin (optionally scoped to a department).
 */
class RoleAssigned extends AuditableEvent
{
    public function __construct(
        Admin $admin,
        ?Model $actor,
        string $role,
        ?int $departmentId = null,
        array $metadata = [],
    ) {
        parent::__construct($actor, $admin, 'role.assigned', [], [], array_merge([
            'role' => $role,
            'department_id' => $departmentId,
        ], $metadata));
    }
}