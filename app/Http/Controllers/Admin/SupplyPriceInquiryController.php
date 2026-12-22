<?php

namespace App\Http\Controllers\Admin;

use App\Actions\PriceInquiry\AttachPriceInquirySupplierAction;
use App\Actions\PriceInquiry\DetachPriceInquirySupplierAction;
use App\Actions\PriceInquiry\SavePriceInquiryQuoteAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\PriceInquiry\AttachPriceInquirySupplierRequest;
use App\Http\Requests\PriceInquiry\SavePriceInquiryQuoteRequest;
use App\Http\Resources\PriceInquiryQuoteResource;
use App\Http\Resources\PriceInquiryRequestResource;
use App\Models\PriceInquiryRequest;
use App\Models\Supplier;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class SupplyPriceInquiryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', PriceInquiryRequest::class);

        $data = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'quoted', 'expired', 'cancelled'])],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $requests = $this->scopeFor(PriceInquiryRequest::query(), PriceInquiryRequest::class)
            ->with(['product', 'requester', 'quotes.supplier.assignedAdmin'])
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->when(isset($data['search']), fn ($q) => $q->where(
                fn ($search) => $search
                    ->whereHas('product', fn ($product) => $product->where('name', 'like', "%{$data['search']}%"))
                    ->orWhereHas('requester', fn ($admin) => $admin->where('first_name', 'like', "%{$data['search']}%"))
            ))
            ->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 15));

        return PriceInquiryRequestResource::collection($requests);
    }

    public function attachSupplier(
        AttachPriceInquirySupplierRequest $request,
        PriceInquiryRequest $priceInquiryRequest,
    ): JsonResponse {
        $this->authorize('attachSupplier', $priceInquiryRequest);

        $supplier = Supplier::findOrFail($request->validated()['supplier_id']);

        (new AttachPriceInquirySupplierAction)->execute(
            $priceInquiryRequest,
            $supplier,
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'price_inquiry' => new PriceInquiryRequestResource(
                $priceInquiryRequest->fresh(['product', 'requester', 'quotes.supplier.assignedAdmin']),
            ),
        ]);
    }

    public function detachSupplier(
        PriceInquiryRequest $priceInquiryRequest,
        Supplier $supplier,
    ): JsonResponse {
        $this->authorize('detachSupplier', $priceInquiryRequest);

        (new DetachPriceInquirySupplierAction)->execute($priceInquiryRequest, $supplier);

        return ApiResponse::success([
            'price_inquiry' => new PriceInquiryRequestResource(
                $priceInquiryRequest->fresh(['product', 'requester', 'quotes.supplier.assignedAdmin']),
            ),
        ]);
    }

    public function saveQuote(
        SavePriceInquiryQuoteRequest $request,
        PriceInquiryRequest $priceInquiryRequest,
        Supplier $supplier,
    ): JsonResponse {
        $this->authorize('saveQuote', [$priceInquiryRequest, $supplier]);

        $quote = (new SavePriceInquiryQuoteAction)->execute(
            $priceInquiryRequest,
            $supplier,
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'quote' => new PriceInquiryQuoteResource($quote),
            'price_inquiry' => new PriceInquiryRequestResource(
                $priceInquiryRequest->fresh(['product', 'requester', 'quotes.supplier.assignedAdmin']),
            ),
        ]);
    }
}
