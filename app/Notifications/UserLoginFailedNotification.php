<?php

namespace App\Notifications;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\AnonymousNotifiable;

class UserLoginFailedNotification extends BaseNotification
{
    public function __construct(
        public readonly ?Model $account,
        public readonly array $metadata = [],
    ) {
    }

    public function toDatabase(Model|AnonymousNotifiable $notifiable): array
    {
        return [
            'title' => 'تلاش ناموفق برای ورود',
            'body' => 'تلاش ناموفقی برای ورود به حساب شما انجام شد.',
            'action_url' => '/account/login-history',
            'severity' => 'warning',
            'context' => [
                'account_id' => $this->account?->getKey(),
                'ip' => $this->metadata['ip'] ?? null,
                'user_agent' => $this->metadata['user_agent'] ?? null,
            ],
        ];
    }
}