<?php

namespace App\Listeners;

use App\Events\UserLoginFailed;
use App\Notifications\UserLoginFailedNotification;

/**
 * Security notification: the account owner is informed about failed login
 * attempts on their account. Opts in to notifying the actor, since failed
 * attempts may come from someone other than the owner.
 */
class UserLoginFailedNotifyListener extends NotifyListener
{
    protected function shouldNotifyActor(): bool
    {
        return true;
    }

    public function handle(UserLoginFailed $event): void
    {
        $event->subject?->notify(new UserLoginFailedNotification($event->subject, $event->metadata));
    }
}