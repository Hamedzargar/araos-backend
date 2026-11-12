<?php

namespace Database\Seeders;

use App\Enums\InquiryStatus;
use App\Enums\SupplierStatus;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Support\ExchangeRate;
use Illuminate\Database\Seeder;

class ProductPricingSeeder extends Seeder
{
    /**
     * Sale = supply × this markup, which keeps the bundle margin above the
     * 30% sellability threshold (1.6 → ~37%).
     */
    protected const SALE_MARKUP = 1.6;

    public function run(): void
    {
        $variations = Product::whereNotNull('parent_id')
            ->whereNotIn('slug', [
                'car-hanger-meshki',
                'fabric-bracelet-abi',
                'bag-hanger-ghermez',
            ])
            ->orderBy('id')
            ->get();

        foreach ($variations as $index => $variation) {
            $supplier = $variation->suppliers()
                ->where('suppliers.status', SupplierStatus::Approved->value)
                ->orderBy('product_supplier.id')
                ->first();

            if (! $supplier) {
                $supplier = Supplier::where('status', SupplierStatus::Approved->value)
                    ->where('is_active', true)
                    ->first();
            }

            if (! $supplier) {
                continue;
            }

            $quotedPrice = 50000 + ($index * 10000);

            $variation->suppliers()->newPivotStatement()
                ->where('product_id', $variation->getKey())
                ->update(['is_primary' => false]);

            $variation->suppliers()->syncWithoutDetaching([
                $supplier->getKey() => [
                    'is_primary' => true,
                    'inquiries_enabled' => true,
                    'supplier_sku' => 'DEMO-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT),
                    'max_capacity' => 10000,
                ],
            ]);

            $dollar = ExchangeRate::tomanToDollar($quotedPrice);

            $variation->suppliers()->updateExistingPivot($supplier->getKey(), [
                'last_quoted_price' => $quotedPrice,
                'last_quoted_price_dollar' => $dollar,
                'last_quoted_at' => now(),
            ]);

            $quote = SupplierQuote::updateOrCreate(
                ['product_id' => $variation->getKey(), 'supplier_id' => $supplier->getKey()],
                [
                    'can_supply' => true,
                    'offered_price' => $quotedPrice,
                    'offered_price_dollar' => $dollar,
                    'unit_of_measure_id' => $variation->unit_of_measure_id,
                    'price_ttl' => now()->addDays(30),
                    'submitted_at' => now(),
                ]
            );

            $quote->leadTimes()->delete();
            $quote->leadTimes()->create([
                'max_quantity' => 10000,
                'normal_days' => 7,
                'vip_days' => 3,
            ]);

            $saleToman = (int) round($quotedPrice * self::SALE_MARKUP);

            $inquiry = Inquiry::where('product_id', $variation->getKey())
                ->where('is_manual', false)
                ->latest('id')
                ->first();

            $attributes = [
                'status' => InquiryStatus::Approved->value,
                'currency' => 'IRT',
                'sale_price_toman' => $saleToman,
                'sale_price_dollar' => ExchangeRate::tomanToDollar($saleToman),
                'sale_price_set_at' => now(),
                'need_sale_review' => false,
            ];

            if ($inquiry) {
                $inquiry->update($attributes);
            } else {
                Inquiry::create($attributes + [
                    'product_id' => $variation->getKey(),
                    'is_manual' => false,
                    'request_code' => Inquiry::generateRequestCode(),
                ]);
            }
        }
    }
}
