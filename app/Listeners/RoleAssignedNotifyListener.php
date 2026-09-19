<?php

namespace App\Listeners;

use App\Events\RoleAssigned;
use App\Notifications\RoleAssignedNotification;

/**
 * Notifies the admin whose role was assigned.
 * Self-assignment (actor == target) produces no notification (rule 6).
 */
class RoleAssignedNotifyListener extends NotifyListener
{
    public function handle(RoleAssigned $event): void
    {
        if (! $this->shouldNotify($event->actor, $event->subject)) {
            return;
        }

        $event->subject->notify(new RoleAssignedNotification(
            $event->subject,
            $event->actor,
            $event->metadata['role'] ?? null,
            $event->metadata['department_id'] ?? null,
        ));
    }
}