<?php

namespace App\Listeners;

use App\Events\ProductUpdated;
use App\Models\Admin;
use App\Notifications\ProductUpdatedNotification;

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
    }
}