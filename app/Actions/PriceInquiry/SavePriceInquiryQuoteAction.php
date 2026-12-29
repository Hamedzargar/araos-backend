<?php

namespace App\Actions\PriceInquiry;

use App\Enums\PriceHistorySource;
use App\Enums\PriceInquiryStatus;
use App\Models\PriceInquiryQuote;
use App\Models\PriceInquiryRequest;
use App\Models\ProductPriceHistory;
use App\Models\Supplier;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SavePriceInquiryQuoteAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(
        PriceInquiryRequest $request,
        Supplier $supplier,
        array $data,
        ?int $adminId = null,
    ): PriceInquiryQuote {
        if ($request->isExpired()) {
            throw ValidationException::withMessages([
                'request' => 'این درخواست استعلام کالا منقضی شده است.',
            ]);
        }

        $product = $request->product;

        if (! $product || ! $product->suppliers()->whereKey($supplier->id)->exists()) {
            throw ValidationException::withMessages([
                'supplier_id' => 'این تامین‌کننده به کالا متصل نیست.',
            ]);
        }

        return DB::transaction(function () use ($request, $supplier, $data, $adminId, $product) {
            $quote = $request->quotes()->updateOrCreate(
                ['supplier_id' => $supplier->id],
                [
                    'price' => $data['price'],
                    'lead_time_days' => (int) $data['lead_time_days'],
                    'description' => $data['description'] ?? null,
                    'expires_at' => now()->addHours(24),
                    'created_by' => $adminId,
                ],
            );

            ProductPriceHistory::create([
                'product_id' => $request->product_id,
                'supplier_id' => $supplier->id,
                'price' => $data['price'],
                'source' => PriceHistorySource::Manual->value,
                'recorded_at' => now(),
                'created_by' => $adminId,
            ]);

            if ($request->status === PriceInquiryStatus::Pending) {
                $request->update(['status' => PriceInquiryStatus::Quoted->value]);
            }

            // sady: با ثبت قیمت تامین‌کننده، وضعیت آیتم/جزء مرتبط هم priced می‌شود
            $this->syncLeadItemStatus($request);

            $actor = Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('products.manage', 'sale-pricing.manage'),
                NotificationCatalog::productPriceChanged($product, (float) $data['price'], $actor),
                $actor,
            );

            Notifier::toAdmins(
                Notifier::withPermission('sales.price-inquiries.manage', 'sales.price-inquiries.view'),
                NotificationCatalog::priceInquiryQuoteSaved($request, $supplier, $actor),
                $actor,
            );

            if ($request->requester) {
                Notifier::toAdmin(
                    $request->requester,
                    NotificationCatalog::priceInquiryAnswered($request, $actor),
                    $actor,
                );
            }

            return $quote->fresh(['supplier.assignedAdmin']);
        });
    }

    /**
     * sady: کالای جدید بعد از ورود اطلاعات و ثبت قیمت تامین، از انتظار قیمت تامین خارج می‌شود.
     */
    protected function syncLeadItemStatus(PriceInquiryRequest $request): void
    {
        if ($request->lead_item_component_id) {
            $component = $request->leadItemComponent()->first();

            if ($component && $component->status === 'pending_price') {
                $component->update(['status' => 'priced']);
            }
        }

        if (! $request->lead_item_id) {
            return;
        }

        $item = $request->leadItem()->first();

        if ($item && $item->status === 'awaiting_supply_price') {
            $item->update(['status' => 'pending_price']);
        }
    }
}
