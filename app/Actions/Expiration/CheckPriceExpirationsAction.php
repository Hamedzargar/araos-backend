<?php

namespace App\Actions\Expiration;

use App\Models\Admin;
use App\Models\Bundle;
use App\Models\BundleBomItem;
use App\Models\Operation;
use App\Models\Product;
use App\Notifications\PriceExpiredNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CheckPriceExpirationsAction
{
    protected int $expiredProducts = 0;

    protected int $expiredOperations = 0;

    /**
     * Daily 45-day expiration cron.
     *
     * @return array<string, int>
     */
    public function execute(): array
    {
        DB::transaction(function () {
            $this->checkProducts();
            $this->checkOperations();
        });

        return [
            'expired_products' => $this->expiredProducts,
            'expired_operations' => $this->expiredOperations,
        ];
    }

    protected function isExpired(?Carbon $lastUpdated, ?Carbon $expirationDate = null): bool
    {
        if ($expirationDate !== null && $expirationDate->isPast()) {
            return true;
        }

        return $lastUpdated !== null && $lastUpdated->lt(now()->subDays(45));
    }

    protected function checkProducts(): void
    {
        Product::query()
            ->where(fn ($q) => $q->where('last_price_updated_at', '<', now()->subDays(45))->orWhere('expiration_date', '<', now()))
            ->get()
            ->each(function (Product $product) {
                if (! $this->isExpired($product->last_price_updated_at, $product->expiration_date)) {
                    return;
                }

                $this->expiredProducts++;

                $bomItems = BundleBomItem::where('product_id', $product->getKey())->get();

                if ($bomItems->isNotEmpty()) {
                    // Mark product and all parent bundles out of stock.
                    $product->update(['is_active' => false]);

                    $bundleIds = $bomItems->pluck('bundle_id')->unique();
                    Bundle::whereKey($bundleIds)->update(['out_of_stock' => true]);

                    $this->notifyProductManager($product, 'out_of_stock');
                }
            });
    }

    protected function checkOperations(): void
    {
        Operation::where('last_price_updated_at', '<', now()->subDays(45))
            ->get()
            ->each(function (Operation $operation) {
                if (! $this->isExpired($operation->last_price_updated_at)) {
                    return;
                }

                $this->expiredOperations++;

                $operation->update(['is_active' => false]);

                $this->notifyProductManager($operation, 'out_of_stock');
            });
    }

    protected function notifyProductManager(Product|Operation $entity, string $reason): void
    {
        Admin::role('super-admin')->get()->each->notify(
            new PriceExpiredNotification($entity, $reason)
        );
    }
}
