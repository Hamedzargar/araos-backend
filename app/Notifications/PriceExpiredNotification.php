<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PriceExpiredNotification extends Notification
{
    use Queueable;

    public function __construct(
        public $entity,
        public string $reason,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'قیمت منقضی شده',
            'message' => 'قیمت مورد نظر بیش از ۴۵ روز است و به حالت ناموجود درآمده است.',
            'entity_type' => $this->entity::class,
            'entity_id' => $this->entity->getKey(),
            'entity_name' => $this->entity->name ?? $this->entity->getKey(),
            'reason' => $this->reason,
        ];
    }
}
