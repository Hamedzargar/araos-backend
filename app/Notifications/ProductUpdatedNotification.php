<?php

namespace App\Notifications;

use App\Models\Admin;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\AnonymousNotifiable;

class ProductUpdatedNotification extends BaseNotification
{
    public function __construct(
        public readonly ?Product $product,
        public readonly ?Model $actor,
    ) {
    }

    public function toDatabase(Admin|AnonymousNotifiable $notifiable): array
    {
        return [
            'title' => 'محصول به‌روزرسانی شد',
            'body' => $this->product
                ? "محصول «{$this->product->name}» به‌روزرسانی شد."
                : 'یک محصول به‌روزرسانی شد.',
            'action_url' => $this->product ? "/products/{$this->product->id}" : '/products',
            'severity' => 'info',
            'context' => [
                'product_id' => $this->product?->id,
                'actor_id' => $this->actor?->getKey(),
            ],
        ];
    }
}