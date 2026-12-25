<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Inquiry\PreviewInquirySalePriceAction;
use App\Actions\Inquiry\SaveInquirySalePriceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inquiry\SaveInquirySalePriceRequest;
use App\Http\Requests\SalePricing\SimulateBundlePriceRequest;
use App\Http\Resources\BundleResource;
use App\Http\Resources\InquiryResource;
use App\Http\Resources\SalePricingBundleResource;
use App\Http\Resources\SalePricingProductResource;
use App\Models\Bundle;
use App\Models\Inquiry;
use App\Support\ApiResponse;
use App\Support\BundlePricingCalculator;
use App\Support\BundleProductUsage;
use App\Support\BundleSelectionResolver;
use App\Support\ExchangeRate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SalePricingController extends Controller
{
    /**
     * sady: حداقل حاشیه سود برای «فعال» بودن وضعیت فروش محصول.
     */
    private function minProfitMargin(): float
    {
        return (float) config('pricing.bundle_min_profit_margin', 30);
    }

    /**
     * sady: شناسه محصولاتی که درخواست‌هایشان نیاز به بازبینی قیمت فروش دارند.
     *
     * @return array<int, int>
     */
    private function flaggedProductIds(): array
    {
        return Inquiry::query()
            ->where('need_sale_review', true)
            ->distinct()
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * sady: فیلتر محصولاتی که حداقل یکی از کالاهایشان نیاز به بازبینی قیمت فروش دارد.
     */
    private function filterBundlesNeedReview(Builder $query): Builder
    {
        $flaggedIds = $this->flaggedProductIds();
        if (empty($flaggedIds)) {
            return $query->whereRaw('1 = 0');
        }

        $bundleIds = (new BundleProductUsage)->bundleIdsUsingProducts($flaggedIds);

        return empty($bundleIds)
            ? $query->whereRaw('1 = 0')
            : $query->whereIn('id', $bundleIds);
    }

    /**
     * Products tab: inquiries with their supply and sale pricing.
     */
    public function products(Request $request): AnonymousResourceCollection
    {
        $inquiries = Inquiry::query()
            ->whereHas('product', fn ($p) => $p->where('is_archived', false))
            ->with([
                'product.parent',
                'product.category',
                'product.brand',
                'product.unitOfMeasure',
                'product.suppliers.assignedAdmin',
            ])
            ->when($request->filled('search'), fn ($q) => $q->whereHas('product', fn ($p) => $p
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('sku', 'like', "%{$request->search}%")))
            ->when($request->boolean('priced_only'), fn ($q) => $q->whereNotNull('sale_price_dollar'))
            ->when($request->boolean('unpriced_only'), fn ($q) => $q->whereNull('sale_price_dollar'))
            // sady: فیلتر کالاهای نیازمند بازبینی قیمت فروش
            ->when($request->boolean('need_sale_review'), fn ($q) => $q->where('need_sale_review', true))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        $counts = (new BundleProductUsage)->bundleCounts($inquiries->pluck('product_id')->all());

        $inquiries->getCollection()->each(function ($inquiry) use ($counts) {
            $inquiry->bundles_count = $counts[$inquiry->product_id] ?? 0;
        });

        return SalePricingProductResource::collection($inquiries);
    }

    /**
     * Bundles tab: bundles with their supply/sale pricing and margin.
     */
    public function bundles(Request $request): AnonymousResourceCollection
    {
        $minMargin = $this->minProfitMargin();

        $bundles = Bundle::query()
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->when($request->boolean('archived'), fn ($q) => $q->where('is_archived', true), fn ($q) => $q->where('is_archived', false))
            // sady: فیلتر وضعیت فروش محصول (فعال = حاشیه سود >= حداقل)
            ->when($request->input('status') === 'active', fn ($q) => $q->where('profit_margin', '>=', $minMargin))
            ->when($request->input('status') === 'inactive', fn ($q) => $q->where(fn ($q) => $q
                ->whereNull('profit_margin')
                ->orWhere('profit_margin', '<', $minMargin)))
            // sady: فیلتر محصولات نیازمند بازبینی قیمت فروش
            ->when($request->boolean('need_sale_review'), fn ($q) => $this->filterBundlesNeedReview($q))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return BundleResource::collection($bundles);
    }

    /**
     * sady: آمار وضعیت‌ها برای کارت‌های صفحه قیمت‌گذاری فروش (هر دو تب).
     */
    public function stats(): JsonResponse
    {
        $minMargin = $this->minProfitMargin();

        $productsBase = fn () => Inquiry::query()
            ->whereHas('product', fn ($p) => $p->where('is_archived', false));

        $products = [
            'total' => $productsBase()->count(),
            'priced' => $productsBase()->whereNotNull('sale_price_dollar')->count(),
            'unpriced' => $productsBase()->whereNull('sale_price_dollar')->count(),
            'need_review' => $productsBase()->where('need_sale_review', true)->count(),
        ];

        $bundlesBase = fn () => Bundle::query()->where('is_archived', false);
        $reviewQuery = $this->filterBundlesNeedReview($bundlesBase());

        $bundles = [
            'total' => $bundlesBase()->count(),
            'active' => $bundlesBase()->where('profit_margin', '>=', $minMargin)->count(),
            'inactive' => $bundlesBase()->where(fn ($q) => $q
                ->whereNull('profit_margin')
                ->orWhere('profit_margin', '<', $minMargin))->count(),
            'need_review' => $reviewQuery->count(),
        ];

        return ApiResponse::success([
            'products' => $products,
            'bundles' => $bundles,
        ]);
    }

    /**
     * Bundle sale pricing page: overall info + per-product supply/sale prices.
     */
    public function showBundle(Bundle $bundle): JsonResponse
    {
        $bundle->load([
            'bundleCategory',
            'bomItems.product.parent',
            'bomItems.product.category',
            'bomItems.product.brand',
            'bomItems.product.unitOfMeasure',
            'brandings.product.parent',
            'brandings.product.category',
            'brandings.product.brand',
            'brandings.product.unitOfMeasure',
        ]);

        return ApiResponse::success(new SalePricingBundleResource($bundle));
    }

    /**
     * Simulate the bundle price with selected alternatives/brandings/custom design.
     */
    public function simulate(SimulateBundlePriceRequest $request, Bundle $bundle): JsonResponse
    {
        $resolver = BundleSelectionResolver::fromArray($request->validated());
        $result = (new BundlePricingCalculator)->simulate($bundle, $resolver);

        return ApiResponse::success([
            'supply_price' => [
                'dollar' => $result['supply_price_dollar'],
                'rial' => $result['supply_price_rial'],
            ],
            'sale_price' => [
                'dollar' => $result['sale_price_dollar'],
                'rial' => $result['sale_price_rial'],
            ],
            'bundle_price' => [
                'dollar' => $result['bundle_price_dollar'],
                'rial' => $result['bundle_price_rial'],
            ],
            'extra_fees' => $result['extra_fees'],
            'extra_fees_amount' => [
                'dollar' => $result['extra_fees_amount_dollar'],
                'rial' => $result['extra_fees_amount_rial'],
            ],
            'profit_margin' => $result['profit_margin'],
            'required_moq' => $result['required_moq'],
            'missing_product_ids' => $result['missing_product_ids'],
            'lines' => array_map(fn (array $line) => [
                'type' => $line['type'],
                'product_id' => $line['product']->getKey(),
                'name' => $line['product']->displayName(),
                'quantity' => $line['quantity'],
                'supply_price' => [
                    'dollar' => $line['supply_price_dollar'],
                    'rial' => ExchangeRate::dollarToRialValue($line['supply_price_dollar']),
                ],
                'sale_price' => [
                    'dollar' => $line['sale_price_dollar'],
                    'rial' => ExchangeRate::dollarToRialValue($line['sale_price_dollar']),
                ],
                'profit_margin' => $line['profit_margin'],
            ], $result['lines']),
        ]);
    }

    /**
     * Live preview of a proposed sale price across affected bundles (no write).
     */
    public function preview(SaveInquirySalePriceRequest $request, Inquiry $inquiry): JsonResponse
    {
        $rial = (float) $request->validated()['price_rial'];

        return ApiResponse::success([
            'inquiry_id' => $inquiry->id,
            'product_id' => $inquiry->product_id,
            'price_rial' => $rial,
            'price_dollar' => ExchangeRate::rialToDollar($rial),
            'bundles' => (new PreviewInquirySalePriceAction)->execute($inquiry, $rial),
        ]);
    }

    /**
     * Persist the sale price and recalculate every affected bundle.
     */
    public function save(SaveInquirySalePriceRequest $request, Inquiry $inquiry): JsonResponse
    {
        $inquiry = (new SaveInquirySalePriceAction)->execute(
            $inquiry,
            (float) $request->validated()['price_rial']
        );

        $bundles = Bundle::query()
            ->whereIn('id', (new BundleProductUsage)->bundleIdsUsingProduct($inquiry->product_id))
            ->orderBy('id')
            ->get();

        return ApiResponse::success([
            'inquiry' => new InquiryResource($inquiry),
            'bundles' => BundleResource::collection($bundles)->resolve(),
        ]);
    }
}
