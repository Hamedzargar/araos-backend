<?php

namespace App\Notifications;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\AnonymousNotifiable;

class RoleAssignedNotification extends BaseNotification
{
    public function __construct(
        public readonly Admin $admin,
        public readonly ?Model $actor,
        public readonly ?string $role,
        public readonly ?int $departmentId,
    ) {}

    public function toDatabase(Admin|AnonymousNotifiable $notifiable): array
    {
        return [
            'title' => 'نقش جدید به شما اختصاص یافت',
            'body' => $this->role
                ? "نقش «{$this->role}» به شما اختصاص یافت."
                : 'نقش جدیدی به شما اختصاص یافت.',
            'action_url' => self::NOTIFICATIONS_URL,
            'severity' => 'info',
            'context' => [
                'admin_id' => $this->admin->id,
                'role' => $this->role,
                'department_id' => $this->departmentId,
                'actor_id' => $this->actor?->getKey(),
            ],
        ];
    }
}
