<?php

namespace App\Listeners;

use App\Events\UserLoggedIn;
use App\Notifications\UserLoggedInNotification;

/**
 * Security notification: the account owner is informed about a successful
 * login. This notification explicitly opts in to notifying the actor,
 * because the actor IS the account owner.
 */
class UserLoggedInNotifyListener extends NotifyListener
{
    protected function shouldNotifyActor(): bool
    {
        return true;
    }

    public function handle(UserLoggedIn $event): void
    {
        $event->subject?->notify(new UserLoggedInNotification($event->subject, $event->metadata));
    }
}