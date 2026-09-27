<?php

namespace App\Actions\Expiration;

use App\Enums\InquiryStatus;
use App\Enums\InquirySupplierStatus;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\BundleBomItem;
use App\Models\Inquiry;
use App\Models\Operation;
use App\Models\Product;
use App\Notifications\PriceExpiredNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CheckPriceExpirationsAction
{
    protected int $expiredProducts = 0;

    protected int $expiredOperations = 0;

    protected int $expiredInquiryPrices = 0;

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
            $this->checkInquiryPriceTtls();
        });

        return [
            'expired_products' => $this->expiredProducts,
            'expired_operations' => $this->expiredOperations,
            'expired_inquiry_prices' => $this->expiredInquiryPrices,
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

    /**
     * When the picked (approved) supplier's price TTL passes, the approved
     * price is no longer valid: the inquiry regresses to pricing (need price)
     * and the supplier's approval is revoked (back to pricing_submitted).
     */
    protected function checkInquiryPriceTtls(): void
    {
        Inquiry::where('status', InquiryStatus::Approved->value)
            ->whereHas('inquirySuppliers', fn ($q) => $q
                ->where('status', InquirySupplierStatus::Approved->value)
                ->whereNotNull('price_ttl')
                ->where('price_ttl', '<', now()))
            ->get()
            ->each(function (Inquiry $inquiry) {
                $this->expiredInquiryPrices++;

                $inquiry->inquirySuppliers()
                    ->where('status', InquirySupplierStatus::Approved->value)
                    ->update(['status' => InquirySupplierStatus::PricingSubmitted->value]);

                $inquiry->update(['status' => InquiryStatus::Pricing->value]);
            });
    }

    protected function notifyProductManager(Product|Operation $entity, string $reason): void
    {
        Admin::role('super-admin')->get()->each->notify(
            new PriceExpiredNotification($entity, $reason)
        );
    }
}
