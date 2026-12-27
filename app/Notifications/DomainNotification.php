<?php

namespace App\Notifications;

use App\Support\NotificationSettings;

/**
 * Catalog-driven database notification.
 *
 * Used by notifications added from the notification catalog. The specific
 * notification type is identified by `key` (also stored in `context.key`) and
 * gated by the per-type notification settings.
 */
class DomainNotification extends BaseNotification
{
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly string $body,
        public readonly string $actionUrl,
        public readonly string $severity = 'info',
        public readonly array $context = [],
    ) {}

    public function via($notifiable): array
    {
        if (! app(NotificationSettings::class)->allows($this->key, $notifiable)) {
            return [];
        }

        return ['database'];
    }

    public function toDatabase($notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'action_url' => $this->actionUrl,
            'severity' => $this->severity,
            'context' => array_merge(['key' => $this->key], $this->context),
        ];
    }
}
