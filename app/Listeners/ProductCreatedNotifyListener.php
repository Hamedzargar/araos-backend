<?php

namespace App\Listeners;

use App\Events\ProductCreated;
use App\Models\Admin;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

/**
 * Notifies active admins when a product is created.
 * The actor is never notified about their own action (rule 6).
 */
class ProductCreatedNotifyListener extends NotifyListener
{
    public function handle(ProductCreated $event): void
    {
        $actor = $event->actor instanceof Admin ? $event->actor : null;

        Notifier::toAdmins(
            Notifier::activeAdmins(),
            NotificationCatalog::productCreated($event->subject, $actor),
            $actor,
        );
    }
}
