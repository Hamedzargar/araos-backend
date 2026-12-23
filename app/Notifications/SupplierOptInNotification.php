<?php

namespace App\Notifications;

use App\Models\Bundle;
use App\Models\BundleBomItem;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

class SupplierOptInNotification extends Notification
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
            'title' => 'فعال‌شدن قیمت‌گذاری خرید تأمین‌کننده',
            'message' => "قیمت‌گذاری خرید خودکار برای «{$this->product->name}» دوباره فعال شد. محصولات آماده برای فعال‌سازی مجدد:",
            'product_id' => $this->product->getKey(),
            'supplier_id' => $this->supplier->getKey(),
            'candidate_bundles' => $this->candidateBundles()->map(fn (Bundle $b) => [
                'id' => $b->getKey(),
                'name' => $b->name,
            ])->values()->all(),
        ];
    }

    protected function candidateBundles(): Collection
    {
        return BundleBomItem::where('product_id', $this->product->getKey())
            ->get()
            ->map(fn ($item) => $item->bundle)
            ->filter(fn ($b) => $b !== null && $b->is_active && ! $b->is_archived);
    }
}
