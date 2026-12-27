<?php

namespace App\Notifications;

use App\Support\NotificationSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Base database notification.
 *
 * Payload shape (stored in notifications.data as jsonb):
 * {
 *   "title": "...",
 *   "body": "...",
 *   "action_url": "/products/123",
 *   "severity": "info|warning|critical",
 *   "context": { ... }
 * }
 *
 * Delivery is gated by the per-type notification settings (enabled + roles).
 */
abstract class BaseNotification extends Notification
{
    use Queueable;

    public const NOTIFICATIONS_URL = '/notifications';

    public function via($notifiable): array
    {
        if (! app(NotificationSettings::class)->allowsClass(static::class, $notifiable)) {
            return [];
        }

        return ['database'];
    }
}
