<?php

namespace App\Notifications;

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
 */
abstract class BaseNotification extends Notification
{
    use Queueable;

    public function via($notifiable): array
    {
        return ['database'];
    }
}