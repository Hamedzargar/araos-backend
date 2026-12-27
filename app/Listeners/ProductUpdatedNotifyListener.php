<?php

namespace App\Listeners;

use App\Events\ProductUpdated;
use App\Models\Admin;
use App\Notifications\ProductUpdatedNotification;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

/**
 * Notifies active admins when a product is updated.
 * The actor is never notified about their own update (rule 6).
 */
class ProductUpdatedNotifyListener extends NotifyListener
{
    public function handle(ProductUpdated $event): void
    {
        $recipients = Admin::query()->where('is_active', true)->get();

        foreach ($recipients as $admin) {
            if (! $this->shouldNotify($event->actor, $admin)) {
                continue;
            }

            $admin->notify(new ProductUpdatedNotification($event->subject, $event->actor));
        }

        $wasArchived = (bool) ($event->before['is_archived'] ?? false);
        $isArchived = (bool) ($event->after['is_archived'] ?? $event->subject->is_archived);

        if (! $wasArchived && $isArchived) {
            $actor = $event->actor instanceof Admin ? $event->actor : null;

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::productArchived($event->subject, $actor),
                $actor,
            );
        }
    }
}
