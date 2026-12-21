<?php

namespace Database\Seeders;

use App\Actions\Inquiry\AssignInquirySuppliersAction;
use App\Actions\Inquiry\GenerateBundleInquiryAction;
use App\Actions\Inquiry\SaveSupplierQuoteAction;
use App\Models\Admin;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\UnitOfMeasure;
use App\Support\JalaliDate;
use Illuminate\Database\Seeder;

class InquirySeeder extends Seeder
{
    public function run(): void
    {
        $admin = Admin::where('email', 'tester@ara.com')->first() ?? Admin::first();

        if (! $admin) {
            return;
        }

        auth('admin-api')->setUser($admin);

        $suppliers = Supplier::where('status', 'approved')
            ->where('is_active', true)
            ->orderBy('id')
            ->take(2)
            ->get();

        $uom = UnitOfMeasure::whereKey(UnitOfMeasure::COUNT_ID)->first();

        if ($suppliers->isEmpty() || ! $uom) {
            return;
        }

        $variations = Product::whereIn('slug', [
            'car-hanger-meshki',
            'fabric-bracelet-abi',
            'bag-hanger-ghermez',
        ])->get()->keyBy('slug');

        $this->createInquiry($variations->get('car-hanger-meshki'), $admin);

        $pricing = $this->createInquiry($variations->get('fabric-bracelet-abi'), $admin);

        if ($pricing) {
            (new AssignInquirySuppliersAction)->execute($pricing, $suppliers->pluck('id')->all());
        }

        $review = $this->createInquiry($variations->get('bag-hanger-ghermez'), $admin);

        if ($review) {
            $review = (new AssignInquirySuppliersAction)->execute($review, $suppliers->pluck('id')->all());

            foreach ($suppliers as $index => $supplier) {
                $review = $review->fresh()->load('product.suppliers.assignedAdmin');

                (new SaveSupplierQuoteAction)->execute($review, $supplier, [
                    'can_supply' => true,
                    'offered_price' => 800000 + ($index * 100000),
                    'unit_of_measure_id' => $uom->getKey(),
                    'lead_time_ranges' => [
                        ['max_quantity' => 10000, 'normal_days' => 7, 'vip_days' => 3],
                    ],
                    'price_ttl' => JalaliDate::toJalali(now()->addDays(30), 'Y/m/d'),
                ]);
            }
        }
    }

    protected function createInquiry(?Product $product, Admin $admin): ?Inquiry
    {
        if (! $product) {
            return null;
        }

        return (new GenerateBundleInquiryAction)->execute($product);
    }
}
