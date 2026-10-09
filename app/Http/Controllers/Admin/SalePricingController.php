<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Inquiry\PreviewInquirySalePriceAction;
use App\Actions\Inquiry\SaveInquirySalePriceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inquiry\SaveInquirySalePriceRequest;
use App\Http\Resources\BundleResource;
use App\Http\Resources\InquiryResource;
use App\Http\Resources\SalePricingBundleResource;
use App\Http\Resources\SalePricingProductResource;
use App\Models\Bundle;
use App\Models\Inquiry;
use App\Support\BundleProductUsage;
use App\Support\ExchangeRate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SalePricingController extends Controller
{
    /**
     * Products tab: inquiries with their supply and sale pricing.
     */
    public function products(Request $request): AnonymousResourceCollection
    {
        $inquiries = Inquiry::query()
            ->with([
                'product.parent',
                'product.category',
                'product.brand',
                'product.unitOfMeasure',
                'product.suppliers.marketer',
            ])
            ->when($request->filled('search'), fn ($q) => $q->whereHas('product', fn ($p) => $p
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('sku', 'like', "%{$request->search}%")))
            ->when($request->boolean('priced_only'), fn ($q) => $q->whereNotNull('sale_price_dollar'))
            ->when($request->boolean('unpriced_only'), fn ($q) => $q->whereNull('sale_price_dollar'))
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
        $bundles = Bundle::query()
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->when($request->boolean('archived'), fn ($q) => $q->where('is_archived', true), fn ($q) => $q->where('is_archived', false))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return BundleResource::collection($bundles);
    }

    /**
     * Bundle sale pricing page: overall info + per-product supply/sale prices.
     */
    public function showBundle(Bundle $bundle): JsonResponse
    {
        $bundle->load([
            'category',
            'bundleCategory',
            'bomItems.product.parent',
            'bomItems.product.category',
            'bomItems.product.brand',
            'bomItems.product.unitOfMeasure',
        ]);

        return response()->json([
            'bundle' => new SalePricingBundleResource($bundle),
        ]);
    }

    /**
     * Live preview of a proposed sale price across affected bundles (no write).
     */
    public function preview(SaveInquirySalePriceRequest $request, Inquiry $inquiry): JsonResponse
    {
        $toman = (float) $request->validated()['price_toman'];

        return response()->json([
            'inquiry_id' => $inquiry->id,
            'product_id' => $inquiry->product_id,
            'price_toman' => $toman,
            'price_dollar' => ExchangeRate::tomanToDollar($toman),
            'bundles' => (new PreviewInquirySalePriceAction)->execute($inquiry, $toman),
        ]);
    }

    /**
     * Persist the sale price and recalculate every affected bundle.
     */
    public function save(SaveInquirySalePriceRequest $request, Inquiry $inquiry): JsonResponse
    {
        $inquiry = (new SaveInquirySalePriceAction)->execute(
            $inquiry,
            (float) $request->validated()['price_toman']
        );

        $bundles = Bundle::query()
            ->whereHas('bomItems', fn ($q) => $q->where('product_id', $inquiry->product_id))
            ->orderBy('id')
            ->get();

        return response()->json([
            'message' => 'قیمت فروش ثبت شد',
            'inquiry' => new InquiryResource($inquiry),
            'bundles' => BundleResource::collection($bundles)->resolve(),
        ]);
    }
}
