<?php

namespace App\Events;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Model;

/**
 * An admin's custom (direct) permissions changed.
 */
class PermissionChanged extends AuditableEvent
{
    public function __construct(
        Admin $admin,
        ?Model $actor,
        array $before,
        array $after,
        array $metadata = [],
    ) {
        parent::__construct($actor, $admin, 'permission.changed', $before, $after, $metadata);
    }
}