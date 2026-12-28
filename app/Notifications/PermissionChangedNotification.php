<?php

namespace App\Notifications;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\AnonymousNotifiable;

class PermissionChangedNotification extends BaseNotification
{
    public function __construct(
        public readonly Admin $admin,
        public readonly ?Model $actor,
        public readonly array $before,
        public readonly array $after,
    ) {}

    public function toDatabase(Admin|AnonymousNotifiable $notifiable): array
    {
        return [
            'title' => 'دسترسی‌های شما تغییر کرد',
            'body' => 'دسترسی‌های سفارشی حساب شما به‌روزرسانی شد.',
            'action_url' => self::NOTIFICATIONS_URL,
            'severity' => 'info',
            'context' => [
                'admin_id' => $this->admin->id,
                'before' => $this->before,
                'after' => $this->after,
                'actor_id' => $this->actor?->getKey(),
            ],
        ];
    }
}
