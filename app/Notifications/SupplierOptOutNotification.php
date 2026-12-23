<?php

namespace App\Notifications;

use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class SupplierOptOutNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Product $product,
        public Supplier $supplier,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'غیرفعال‌شدن قیمت‌گذاری خرید تأمین‌کننده',
            'message' => "قیمت‌گذاری خرید خودکار برای «{$this->product->name}» توسط تأمین‌کننده غیرفعال شد.",
            'product_id' => $this->product->getKey(),
            'supplier_id' => $this->supplier->getKey(),
        ];
    }
}
