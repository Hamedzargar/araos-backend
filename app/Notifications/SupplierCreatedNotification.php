<?php

namespace App\Notifications;

use App\Models\Admin;
use App\Models\Supplier;
use Illuminate\Notifications\AnonymousNotifiable;

class SupplierCreatedNotification extends BaseNotification
{
    public function __construct(
        public readonly Supplier $supplier,
        public readonly ?Admin $actor = null,
    ) {}

    public function toDatabase(Admin|AnonymousNotifiable $notifiable): array
    {
        return [
            'title' => 'تأمین‌کننده جدید ثبت شد',
            'body' => "تأمین‌کننده «{$this->supplier->name}» ثبت شد و در انتظار بررسی است.",
            'action_url' => "/suppliers/{$this->supplier->id}",
            'severity' => 'info',
            'context' => [
                'supplier_id' => $this->supplier->id,
                'actor_id' => $this->actor?->getKey(),
            ],
        ];
    }
}