<?php

namespace App\Notifications;

use App\Models\Admin;
use App\Models\SupplyOrder;
use App\Support\JalaliDate;
use Illuminate\Notifications\AnonymousNotifiable;

class SupplyOrderDeliveryDateChangedNotification extends BaseNotification
{
    public function __construct(
        public readonly SupplyOrder $order,
        public readonly string $newDate,
        public readonly ?Admin $actor = null,
    ) {}

    public function toDatabase(Admin|AnonymousNotifiable $notifiable): array
    {
        $date = JalaliDate::toJalaliDate($this->newDate) ?? $this->newDate;
        $code = $this->order->invoice?->pre_invoice_code;
        $label = $code ? "سفارش {$code}" : "سفارش #{$this->order->id}";

        return [
            'title' => 'تغییر تاریخ تحویل سفارش',
            'body' => "تاریخ تحویل {$label} به {$date} تغییر یافت.",
            'action_url' => $this->order->invoice_id
                ? "/pre-invoices/{$this->order->invoice_id}"
                : '/pre-invoices',
            'severity' => 'warning',
            'context' => [
                'supply_order_id' => $this->order->id,
                'invoice_id' => $this->order->invoice_id,
                'new_delivery_date' => $date,
                'actor_id' => $this->actor?->getKey(),
            ],
        ];
    }
}
