<?php

namespace App\Listeners;

use App\Events\PermissionChanged;
use App\Notifications\PermissionChangedNotification;

/**
 * Notifies the admin whose custom permissions changed.
 * Self-change (actor == target) produces no notification (rule 6).
 */
class PermissionChangedNotifyListener extends NotifyListener
{
    public function handle(PermissionChanged $event): void
    {
        if (! $this->shouldNotify($event->actor, $event->subject)) {
            return;
        }

        $event->subject->notify(new PermissionChangedNotification(
            $event->subject,
            $event->actor,
            $event->before,
            $event->after,
        ));
    }
}