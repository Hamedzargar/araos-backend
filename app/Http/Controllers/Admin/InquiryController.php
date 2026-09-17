<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Inquiry\CreateManualInquiryAction;
use App\Actions\Inquiry\SubmitInquiryAction;
use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inquiry\CreateManualInquiryRequest;
use App\Http\Requests\Inquiry\SubmitInquiryRequest;
use App\Http\Resources\InquiryResource;
use App\Models\Inquiry;
use App\Models\InquirySupplier;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InquiryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Inquiry::class);

        $inquiries = $this->scopeFor(Inquiry::query(), Inquiry::class)
            ->with(['product', 'bundle', 'inquirySuppliers.supplier', 'leadTimes'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('is_manual'), fn ($q) => $q->where('is_manual', $request->boolean('is_manual')))
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->product_id))
            ->when($request->filled('bundle_id'), fn ($q) => $q->where('bundle_id', $request->bundle_id))
            ->when($request->filled('supplier_id'), fn ($q) => $q->whereHas('inquirySuppliers', fn ($s) => $s->where('supplier_id', $request->supplier_id)))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return InquiryResource::collection($inquiries);
    }

    public function show(Inquiry $inquiry): InquiryResource
    {
        $this->authorize('view', $inquiry);

        $inquiry->load(['product', 'bundle', 'inquirySuppliers.supplier', 'leadTimes', 'requestedBy']);

        return new InquiryResource($inquiry);
    }

    public function createManual(CreateManualInquiryRequest $request): JsonResponse
    {
        $this->authorize('createManual', Inquiry::class);

        $product = Product::findOrFail($request->product_id);

        $inquiry = (new CreateManualInquiryAction)->execute($product, $request->user(), $request->input('notes'));

        return response()->json([
            'message' => 'استعلام دستی ایجاد شد (اعتبار ۲۴ ساعت)',
            'inquiry' => new InquiryResource($inquiry->load('inquirySuppliers.supplier')),
        ], 201);
    }

    public function submit(SubmitInquiryRequest $request, InquirySupplier $inquirySupplier): JsonResponse
    {
        $inquiry = $inquirySupplier->inquiry;
        $this->authorize('submit', $inquiry);

        $inquirySupplier = (new SubmitInquiryAction)->execute($inquirySupplier, $request->validated());

        return response()->json([
            'message' => 'پاسخ تأمین‌کننده ثبت شد',
            'inquiry_supplier' => $inquirySupplier,
        ]);
    }

    public function cancel(Inquiry $inquiry): JsonResponse
    {
        $this->authorize('cancel', $inquiry);

        $inquiry->update(['status' => InquiryStatus::Cancelled->value]);

        return response()->json(['message' => 'استعلام لغو شد']);
    }
}