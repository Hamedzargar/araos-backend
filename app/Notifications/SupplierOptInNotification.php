<?php

namespace App\Notifications;

use App\Models\Admin;
use App\Models\Bundle;
use App\Models\BundleBomItem;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Collection;

class SupplierOptInNotification extends BaseNotification
{
    public function __construct(
        public Product $product,
        public Supplier $supplier,
    ) {}

    public function toDatabase(Admin|AnonymousNotifiable $notifiable): array
    {
        return [
            'title' => 'فعال‌شدن قیمت‌گذاری خرید تأمین‌کننده',
            'body' => "قیمت‌گذاری خرید خودکار برای «{$this->product->name}» دوباره فعال شد. محصولات آماده برای فعال‌سازی مجدد:",
            'action_url' => "/products/{$this->product->getKey()}",
            'severity' => 'info',
            'context' => [
                'product_id' => $this->product->getKey(),
                'supplier_id' => $this->supplier->getKey(),
                'candidate_bundles' => $this->candidateBundles()->map(fn (Bundle $b) => [
                    'id' => $b->getKey(),
                    'name' => $b->name,
                ])->values()->all(),
            ],
        ];
    }

    protected function candidateBundles(): Collection
    {
        return BundleBomItem::where('product_id', $this->product->getKey())
            ->get()
            ->map(fn ($item) => $item->bundle)
            ->filter(fn ($b) => $b !== null && ! $b->is_archived);
    }
}
