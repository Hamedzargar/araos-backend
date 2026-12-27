<?php

namespace App\Notifications;

use App\Models\Admin;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Notifications\AnonymousNotifiable;

class SupplierOptOutNotification extends BaseNotification
{
    public function __construct(
        public Product $product,
        public Supplier $supplier,
    ) {}

    public function toDatabase(Admin|AnonymousNotifiable $notifiable): array
    {
        return [
            'title' => 'غیرفعال‌شدن قیمت‌گذاری خرید تأمین‌کننده',
            'body' => "قیمت‌گذاری خرید خودکار برای «{$this->product->name}» توسط تأمین‌کننده غیرفعال شد.",
            'action_url' => "/products/{$this->product->getKey()}",
            'severity' => 'warning',
            'context' => [
                'product_id' => $this->product->getKey(),
                'supplier_id' => $this->supplier->getKey(),
            ],
        ];
    }
}
