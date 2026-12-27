<?php

namespace App\Listeners;

use App\Events\ProductDeleted;
use App\Models\Admin;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

/**
 * Notifies active admins when a product is deleted.
 * The actor is never notified about their own action (rule 6).
 */
class ProductDeletedNotifyListener extends NotifyListener
{
    public function handle(ProductDeleted $event): void
    {
        $actor = $event->actor instanceof Admin ? $event->actor : null;

        Notifier::toAdmins(
            Notifier::activeAdmins(),
            NotificationCatalog::productDeleted($event->subject, $actor),
            $actor,
        );
    }
}
