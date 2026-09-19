<?php

namespace App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;

/**
 * Base class for notification listeners.
 *
 * - Runs on the queue (ShouldQueue) so notification fan-out never blocks
 *   or fails the request.
 * - Enforces rule 6: the actor is excluded from being notified about their
 *   own action unless the concrete listener opts in via shouldNotifyActor().
 */
abstract class NotifyListener implements ShouldQueue
{
    public string $queue = 'notifications';

    /**
     * Whether the actor may be notified about their own action.
     */
    protected function shouldNotifyActor(): bool
    {
        return false;
    }

    /**
     * True when the given model is the actor who performed the action.
     */
    protected function isActor(?Model $actor, Model $notifiable): bool
    {
        return $actor !== null
            && get_class($actor) === get_class($notifiable)
            && $actor->getKey() === $notifiable->getKey();
    }

    /**
     * Rule 6 gate: skip the actor unless the notification opts in.
     */
    protected function shouldNotify(?Model $actor, Model $notifiable): bool
    {
        return $this->shouldNotifyActor() || ! $this->isActor($actor, $notifiable);
    }
}